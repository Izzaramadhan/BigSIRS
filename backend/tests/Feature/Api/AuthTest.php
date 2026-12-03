<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_generate_captcha()
    {
        $response = $this->getJson('/api/v1/auth/captcha');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'captcha_id',
                    'captcha_image',
                    'expires_in',
                ],
            ]);

        $captchaId = $response->json('data.captcha_id');
        $this->assertTrue(Cache::has('captcha_'.$captchaId));
    }

    public function test_can_login_with_valid_username_and_captcha()
    {
        Log::spy();

        $user = User::factory()->create([
            'username' => 'johndoe',
            'password' => bcrypt('password123'),
        ]);

        $captchaId = 'test-uuid';
        Cache::put('captcha_'.$captchaId, Hash::make('ABCDE'), 300);

        $response = $this->postJson('/api/v1/auth/login', [
            'username' => 'johndoe',
            'password' => 'password123',
            'captcha_id' => $captchaId,
            'captcha_answer' => 'abcde', // test lowercase is normalized
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['data' => ['token', 'user']]);

        Log::shouldNotHaveReceived('info', function (string $message, array $context = []): bool {
            return $message === 'Login Attempt Info'
                || array_key_exists('db_host', $context)
                || array_key_exists('db_port', $context)
                || array_key_exists('db_database', $context)
                || array_key_exists('env_db_host', $context)
                || array_key_exists('gethostname', $context);
        });
    }

    public function test_sanctum_token_expiration_is_configured_and_enforced(): void
    {
        $expiration = config('sanctum.expiration');
        $this->assertIsInt($expiration);
        $this->assertGreaterThan(0, $expiration);

        $user = User::factory()->create([
            'username' => 'token.expiry.user',
            'password' => bcrypt('password123'),
        ]);

        $captchaId = 'expiry-uuid';
        Cache::put('captcha_'.$captchaId, Hash::make('ABCDE'), 300);

        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'username' => 'token.expiry.user',
            'password' => 'password123',
            'captcha_id' => $captchaId,
            'captcha_answer' => 'ABCDE',
        ])->assertOk();

        $plainTextToken = (string) $loginResponse->json('data.token');
        $accessToken = PersonalAccessToken::findToken($plainTextToken);

        $this->assertNotNull($accessToken);
        $this->assertNotNull($accessToken->expires_at);

        $this->withHeaders([
            'Authorization' => 'Bearer '.$plainTextToken,
        ])->getJson('/api/v1/auth/me')->assertOk();

        $this->travel($expiration + 1)->minutes();
        $this->app['auth']->forgetGuards();

        $this->withHeaders([
            'Authorization' => 'Bearer '.$plainTextToken,
        ])->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_cannot_login_with_invalid_captcha()
    {
        $user = User::factory()->create([
            'username' => 'johndoe',
            'password' => bcrypt('password123'),
        ]);

        $captchaId = 'test-uuid';
        Cache::put('captcha_'.$captchaId, Hash::make('ABCDE'), 300);

        $response = $this->postJson('/api/v1/auth/login', [
            'username' => 'johndoe',
            'password' => 'password123',
            'captcha_id' => $captchaId,
            'captcha_answer' => 'WRONG',
        ]);

        $response->assertStatus(401)
            ->assertJson(['message' => 'Username, password, atau kode keamanan tidak valid.']);
    }

    public function test_cannot_login_with_invalid_username()
    {
        $captchaId = 'test-uuid';
        Cache::put('captcha_'.$captchaId, Hash::make('ABCDE'), 300);

        $response = $this->postJson('/api/v1/auth/login', [
            'username' => 'wronguser',
            'password' => 'password123',
            'captcha_id' => $captchaId,
            'captcha_answer' => 'abcde',
        ]);

        $response->assertStatus(401);
    }

    public function test_can_access_me_with_token()
    {
        $user = User::factory()->create();
        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
        ])->getJson('/api/v1/auth/me');

        $response->assertStatus(200);
    }

    public function test_cannot_access_me_without_token()
    {
        $response = $this->getJson('/api/v1/auth/me');
        $response->assertStatus(401);
    }

    public function test_can_logout()
    {
        $user = User::factory()->create();
        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
        ])->postJson('/api/v1/auth/logout');

        $response->assertStatus(200);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
        ]);
    }
}
