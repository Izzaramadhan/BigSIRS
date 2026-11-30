import { spawnSync } from 'node:child_process'
import { globSync } from 'node:fs'
import process from 'node:process'
import { fileURLToPath } from 'node:url'
import { designSystemFiles } from '../eslint.config.js'

const files = [...new Set(globSync(designSystemFiles))].sort()

if (files.length === 0) {
  throw new Error('Tidak ada file yang cocok dengan cakupan lint design system.')
}

const linters = [
  new URL('bin/oxlint', import.meta.resolve('oxlint/package.json')),
  new URL('bin/eslint.js', import.meta.resolve('eslint/package.json')),
]

for (const linter of linters) {
  const result = spawnSync(process.execPath, [fileURLToPath(linter), ...files], { stdio: 'inherit' })
  if (result.error) throw result.error
  if (result.status !== 0) process.exitCode = 1
}
