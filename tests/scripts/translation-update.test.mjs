// SPDX-License-Identifier: AGPL-3.0-or-later

import assert from 'node:assert/strict'
import { spawnSync } from 'node:child_process'
import { chmodSync, copyFileSync, existsSync, lstatSync, mkdirSync, mkdtempSync, readFileSync, rmSync, symlinkSync, writeFileSync } from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const repository = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')

function write(root, name, content) {
    const target = path.join(root, name)
    mkdirSync(path.dirname(target), { recursive: true })
    writeFileSync(target, content)
}

function fixture(t) {
    const root = mkdtempSync(path.join(os.tmpdir(), 'translation-update-test-'))
    t.after(() => rmSync(root, { recursive: true, force: true }))
    const app = path.join(root, 'cafevdb')
    mkdirSync(path.join(app, 'translationfiles/de_DE'), { recursive: true })
    mkdirSync(path.join(app, 'l10n'), { recursive: true })
    copyFileSync(path.join(repository, 'translationfiles/update.sh'), path.join(app, 'translationfiles/update.sh'))
    write(app, '.l10nignore', 'build/\ndev-scripts/\ntests/\njs/\n')
    write(app, 'src/example.js', "t('cafevdb', 'Source string');\n")
    write(app, 'src/js/other.js', "t('cafevdb', 'Nested source');\n")
    mkdirSync(path.join(app, 'src/nested'), { recursive: true })
    symlinkSync('../../l10n', path.join(app, 'src/nested/l10n'))
    write(app, 'build/artifacts/app/l10n/de.js', 'do not change')
    write(app, 'build/artifacts/app/js/broken.js', 'do not extract')
    write(app, 'translationfiles/additions/extra.pot', '')
    write(app, 'translationfiles/generate-pot-files-for-php-constants.sh', '#!/bin/bash\n')
    write(app, 'dev-scripts/extract-translatable-enum-values.php', '<?php\n')
    const catalog = 'msgid ""\nmsgstr ""\n"Content-Type: text/plain; charset=UTF-8\\n"\n\nmsgid "Source string"\nmsgstr "Translation"\n'
    write(app, 'translationfiles/de/cafevdb.po', catalog)
    write(app, 'translationfiles/templates/cafevdb.pot', 'original template')
    symlinkSync('../de/cafevdb.po', path.join(app, 'translationfiles/de_DE/cafevdb.po'))
    write(root, 'tool.php', `<?php
if ($argv[1] === 'create-pot-files') {
    if (is_dir('build') || !is_file('src/example.js') || !is_file('src/js/other.js')
        || file_exists('src/nested/l10n')) { exit(1); }
    if (getenv('EXTRACTION_WARNING')) { fwrite(STDERR, "xgettext: warning\\n"); }
    file_put_contents('translationfiles/templates/cafevdb.pot',
        "msgid \\"\\"\\nmsgstr \\"\\"\\n\\"Content-Type: text/plain; charset=UTF-8\\\\n\\"\\n\\n"
        . "#: " . getcwd() . "/src/example.js:1\\nmsgid \\"Source string\\"\\nmsgstr \\"\\"\\n");
} elseif ($argv[1] === 'convert-po-files') {
    file_put_contents('l10n/de.json', 'converted');
} else { exit(1); }
`)
    return { root, app, catalog }
}

test('translation update excludes built apps and preserves catalog symlinks and backups', (t) => {
    const { root, app, catalog } = fixture(t)
    const result = spawnSync('bash', ['translationfiles/update.sh', 'de_DE'], {
        cwd: app,
        encoding: 'utf8',
        env: { ...process.env, CLOUDTOOL: path.join(root, 'tool.php'), XDEBUG_MODE: 'off' },
    })
    assert.equal(result.status, 0, result.stderr)
    assert.ok(lstatSync(path.join(app, 'translationfiles/de_DE/cafevdb.po')).isSymbolicLink())
    assert.equal(readFileSync(path.join(app, 'translationfiles/de/cafevdb.po.~1~'), 'utf8'), catalog)
    assert.match(readFileSync(path.join(app, 'translationfiles/templates/cafevdb.pot'), 'utf8'), /#: src\/example\.js:1/)
    assert.equal(readFileSync(path.join(app, 'build/artifacts/app/l10n/de.js'), 'utf8'), 'do not change')
    assert.equal(readFileSync(path.join(app, 'l10n/de.json'), 'utf8'), 'converted')
})

test('translation update leaves outputs untouched when the tool fails', (t) => {
    const { root, app, catalog } = fixture(t)
    const result = spawnSync('bash', ['translationfiles/update.sh'], {
        cwd: app,
        encoding: 'utf8',
        env: { ...process.env, CLOUDTOOL: path.join(root, 'missing.php'), XDEBUG_MODE: 'off' },
    })
    assert.notEqual(result.status, 0)
    assert.equal(readFileSync(path.join(app, 'translationfiles/de/cafevdb.po'), 'utf8'), catalog)
    assert.equal(readFileSync(path.join(app, 'translationfiles/templates/cafevdb.pot'), 'utf8'), 'original template')
    assert.ok(!existsSync(path.join(app, 'l10n/de.json')))
})

test('translation update completes when extraction emits non-fatal warnings', (t) => {
    const { root, app, catalog } = fixture(t)
    const result = spawnSync('bash', ['translationfiles/update.sh'], {
        cwd: app,
        encoding: 'utf8',
        env: { ...process.env, CLOUDTOOL: path.join(root, 'tool.php'), EXTRACTION_WARNING: '1', XDEBUG_MODE: 'off' },
    })
    assert.equal(result.status, 0, result.stderr)
    assert.match(result.stderr, /xgettext: warning/)
    assert.ok(readFileSync(path.join(app, 'translationfiles/de/cafevdb.po'), 'utf8').includes('Source string'))
    assert.match(readFileSync(path.join(app, 'translationfiles/templates/cafevdb.pot'), 'utf8'), /Source string/)
})

test('constant extraction propagates PHP failures', (t) => {
    const { root, app } = fixture(t)
    copyFileSync(
        path.join(repository, 'translationfiles/generate-pot-files-for-php-constants.sh'),
        path.join(app, 'translationfiles/generate-pot-files-for-php-constants.sh'),
    )
    write(app, 'lib/example.php', '<?php $l->t(\\Example::MESSAGE);\n')
    write(root, 'bin/php', '#!/bin/sh\nexit 42\n')
    chmodSync(path.join(root, 'bin/php'), 0o755)
    const result = spawnSync('bash', ['translationfiles/generate-pot-files-for-php-constants.sh'], {
        cwd: app,
        encoding: 'utf8',
        env: { ...process.env, PATH: `${path.join(root, 'bin')}:${process.env.PATH}` },
    })
    assert.equal(result.status, 42, result.stderr)
})
