<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;
use Throwable;

class LegacyConnectionUnavailableException extends RuntimeException
{
    public const string DEFAULT_MESSAGE = 'Koneksi ke database SIMRS legacy gagal atau tidak dapat dijangkau saat mode legacy aktif. Operasi dihentikan untuk mencegah ketidaksinkronan data.';

    public function __construct(
        string $message = self::DEFAULT_MESSAGE,
        private readonly int $statusCode = 503,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
        ], $this->statusCode);
    }
}
