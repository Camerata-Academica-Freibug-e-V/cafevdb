/**
 * @license AGPL-3.0-or-later
 */

import { spawnSync } from 'node:child_process';
import path from 'node:path';
import { describe, expect, it } from 'vitest';

describe('generated DTO modules', () => {
  it('resolves imports from descendant namespaces', () => {
    const root = path.resolve(__dirname, '../../../../..');
    const result = spawnSync(path.join(root, 'node_modules/.bin/tsc'), [
      '--ignoreConfig',
      '--noEmit',
      '--allowImportingTsExtensions',
      '--target', 'es2022',
      '--module', 'nodenext',
      path.join(root, 'build/ts-types/php-modules/Controller/DTO.ts'),
    ], { encoding: 'utf8' });

    expect(result.error).toBeUndefined();
    expect(result.stdout + result.stderr).toBe('');
    expect(result.status).toBe(0);
  });
});
