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
    const app = path.join(root, 'nextcloud/apps/cafevdb')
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
    write(app, 'dev-scripts/lib/scripts/console-setup.php', '<?php\n')
    write(app, 'vendor/autoload.php', '<?php\n')
    write(app, 'vendor-wrapped/autoload.php', '<?php\n')
    write(root, 'nextcloud/lib/versioncheck.php', '<?php\n')
    write(root, 'nextcloud/lib/base.php', '<?php\n')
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
    $mtime = is_file('l10n/de.json') ? filemtime('l10n/de.json') : false;
    file_put_contents('l10n/de.json', 'converted');
    if ($mtime !== false && getenv('PRESERVE_MTIME')) { touch('l10n/de.json', $mtime); }
} else { exit(1); }
`)
    return { root, app, catalog }
}

function installEnumExtractor(app) {
    copyFileSync(
        path.join(repository, 'dev-scripts/extract-translatable-enum-values.php'),
        path.join(app, 'dev-scripts/extract-translatable-enum-values.php'),
    )
    write(app, 'appinfo/info.xml', '<?xml version="1.0"?><info><id>cafevdb</id><name>CafeVDB</name><namespace>CAFEVDB</namespace></info>\n')
    write(app, 'dev-scripts/lib/scripts/console-setup.php', '<?php\n')
    write(app, 'vendor/autoload.php', `<?php
spl_autoload_register(function ($class) {
    $prefix = 'OCA\\\\CAFEVDB\\\\';
    if (str_starts_with($class, $prefix)) {
        require __DIR__ . '/../lib/' . str_replace('\\\\', '/', substr($class, strlen($prefix))) . '.php';
    }
});
`)
    write(app, 'vendor-wrapped/autoload.php', '<?php\n')
    write(app, 'lib/Example.php', `<?php
namespace OCA\\CAFEVDB;
enum Example: string {
    case FIRST = 'first';
    public static function getL10NValues() { return []; }
    public static function l10nTag() { return 'enum:'; }
    public static function toArray() { return ['FIRST' => 'first']; }
}
`)
    write(app, 'lib/Nested/Other.php', `<?php
namespace OCA\\CAFEVDB\\Nested;
enum Other: string {
    case SECOND = 'second';
    public static function getL10NValues() { return []; }
    public static function l10nTag() { return 'enum:'; }
    public static function toArray() { return ['SECOND' => 'second']; }
}
`)
    write(app, 'lib/.ignored/Hidden.php', '<?php\nenum Hidden: string { case HIDDEN = "hidden"; }\n')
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
    assert.match(result.stderr, /Missing or unreadable translation dependency: .*missing\.php/)
    assert.equal(readFileSync(path.join(app, 'translationfiles/de/cafevdb.po'), 'utf8'), catalog)
    assert.equal(readFileSync(path.join(app, 'translationfiles/templates/cafevdb.pot'), 'utf8'), 'original template')
    assert.ok(!existsSync(path.join(app, 'l10n/de.json')))
})

test('translation update reports missing app dependencies before extraction', (t) => {
    const { root, app, catalog } = fixture(t)
    rmSync(path.join(app, 'vendor/autoload.php'))
    const result = spawnSync('bash', ['translationfiles/update.sh'], {
        cwd: app,
        encoding: 'utf8',
        env: { ...process.env, CLOUDTOOL: path.join(root, 'tool.php'), XDEBUG_MODE: 'off' },
    })
    assert.notEqual(result.status, 0)
    assert.match(result.stderr, /Missing or unreadable translation dependency: .*vendor\/autoload\.php/)
    assert.doesNotMatch(result.stdout, /Extracting translation template/)
    assert.equal(readFileSync(path.join(app, 'translationfiles/de/cafevdb.po'), 'utf8'), catalog)
    assert.equal(readFileSync(path.join(app, 'translationfiles/templates/cafevdb.pot'), 'utf8'), 'original template')
})

test('translation update publishes changed translations with the same size and timestamp', (t) => {
    const { root, app } = fixture(t)
    write(app, 'l10n/de.json', 'previous!')
    const result = spawnSync('bash', ['translationfiles/update.sh'], {
        cwd: app,
        encoding: 'utf8',
        env: { ...process.env, CLOUDTOOL: path.join(root, 'tool.php'), PRESERVE_MTIME: '1', XDEBUG_MODE: 'off' },
    })
    assert.equal(result.status, 0, result.stderr)
    assert.equal(readFileSync(path.join(app, 'l10n/de.json'), 'utf8'), 'converted')
})

test('real Nextcloud tool extracts and publishes a new source string', {
    skip: !process.env.TRANSLATIONTOOL_PHAR,
}, (t) => {
    const { app } = fixture(t)
    installEnumExtractor(app)
    write(app, 'src/example.js', "t('cafevdb', 'Source string');\nt('cafevdb', 'New source string');\n")
    const result = spawnSync('bash', ['translationfiles/update.sh'], {
        cwd: app,
        encoding: 'utf8',
        env: { ...process.env, CLOUDTOOL: process.env.TRANSLATIONTOOL_PHAR, XDEBUG_MODE: 'off' },
    })
    assert.equal(result.status, 0, `${result.stdout}\n${result.stderr}`)
    assert.match(readFileSync(path.join(app, 'translationfiles/templates/cafevdb.pot'), 'utf8'), /msgid "New source string"/)
    assert.match(readFileSync(path.join(app, 'translationfiles/templates/cafevdb.pot'), 'utf8'), /msgid "enum:first"/)
    assert.match(readFileSync(path.join(app, 'translationfiles/de/cafevdb.po'), 'utf8'), /msgid "New source string"/)
    assert.match(readFileSync(path.join(app, 'translationfiles/de/cafevdb.po'), 'utf8'), /msgid "enum:first"/)
    assert.equal(JSON.parse(readFileSync(path.join(app, 'l10n/de.json'), 'utf8')).translations['Source string'], 'Translation')
    assert.match(result.stdout, /Translation update complete/)
})

test('enum extraction does not require Symfony Finder', (t) => {
    const { app } = fixture(t)
    installEnumExtractor(app)
    const result = spawnSync('php', ['dev-scripts/extract-translatable-enum-values.php'], {
        cwd: app,
        encoding: 'utf8',
        env: { ...process.env, XDEBUG_MODE: 'off' },
    })
    assert.equal(result.status, 0, `${result.stdout}\n${result.stderr}`)
    assert.match(result.stdout, /#: lib\/Example\.php:\d+/)
    assert.match(result.stdout, /msgid "enum:first"/)
    assert.match(result.stdout, /#: lib\/Nested\/Other\.php:\d+/)
    assert.match(result.stdout, /msgid "enum:second"/)
    assert.doesNotMatch(result.stdout, /Hidden/)
})

test('translation update reports enum bootstrap errors written to stdout', (t) => {
    const { root, app, catalog } = fixture(t)
    write(app, 'dev-scripts/extract-translatable-enum-values.php', '<?php echo "Bootstrap failed\\n"; exit(42);\n')
    const result = spawnSync('bash', ['translationfiles/update.sh'], {
        cwd: app,
        encoding: 'utf8',
        env: { ...process.env, CLOUDTOOL: path.join(root, 'tool.php'), XDEBUG_MODE: 'off' },
    })
    assert.equal(result.status, 42, result.stderr)
    assert.match(result.stderr, /Bootstrap failed/)
    assert.match(result.stderr, /Failed to extract translatable enum values/)
    assert.equal(readFileSync(path.join(app, 'translationfiles/de/cafevdb.po'), 'utf8'), catalog)
    assert.equal(readFileSync(path.join(app, 'translationfiles/templates/cafevdb.pot'), 'utf8'), 'original template')
})

test('translation update reports constant bootstrap errors written to stdout', (t) => {
    const { root, app, catalog } = fixture(t)
    copyFileSync(
        path.join(repository, 'translationfiles/generate-pot-files-for-php-constants.sh'),
        path.join(app, 'translationfiles/generate-pot-files-for-php-constants.sh'),
    )
    write(app, 'lib/example.php', '<?php $l->t(\\Example::MESSAGE);\n')
    write(app, 'dev-scripts/extract-constants.php', '<?php echo "Constant bootstrap failed\\n"; exit(42);\n')
    const result = spawnSync('bash', ['translationfiles/update.sh'], {
        cwd: app,
        encoding: 'utf8',
        env: { ...process.env, CLOUDTOOL: path.join(root, 'tool.php'), XDEBUG_MODE: 'off' },
    })
    assert.equal(result.status, 42, result.stderr)
    assert.match(result.stderr, /Constant bootstrap failed/)
    assert.match(result.stderr, /Failed to extract .*Example::MESSAGE/)
    assert.equal(readFileSync(path.join(app, 'translationfiles/de/cafevdb.po'), 'utf8'), catalog)
    assert.equal(readFileSync(path.join(app, 'translationfiles/templates/cafevdb.pot'), 'utf8'), 'original template')
})

test('translation update completes when extraction emits non-fatal warnings', (t) => {
    const { root, app } = fixture(t)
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
    write(root, 'bin/php', '#!/bin/sh\necho "Bootstrap failed"\nexit 42\n')
    chmodSync(path.join(root, 'bin/php'), 0o755)
    const result = spawnSync('bash', ['translationfiles/generate-pot-files-for-php-constants.sh'], {
        cwd: app,
        encoding: 'utf8',
        env: { ...process.env, PATH: `${path.join(root, 'bin')}:${process.env.PATH}` },
    })
    assert.equal(result.status, 42, result.stderr)
    assert.match(result.stderr, /Bootstrap failed/)
    assert.match(result.stderr, /Failed to extract .*Example::MESSAGE/)
})
