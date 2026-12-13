'use strict';

const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const release = require('../../tools/release.js');

test('components.json matches the package manifest and src/', () => {
  const xml = fs.readFileSync(path.join(release.ROOT, 'pkg_joomgarticle.xml'), 'utf8');
  const listed = [...xml.matchAll(/<file [^>]*>([^<]+)\.zip<\/file>/g)].map((m) => m[1]).sort();
  assert.deepStrictEqual(release.SOURCES.map((c) => c.dir).sort(), listed);
  for (const c of release.SOURCES) assert.ok(fs.existsSync(path.join(release.ROOT, 'src', c.dir, c.element + '.xml')));
});

test('the plugins have the version of the package', () => {
  const v = (f) => release.manifestVersion(fs.readFileSync(path.join(release.ROOT, f), 'utf8'));
  for (const f of Object.values(release.MANIFESTS)) assert.strictEqual(v(f), v(release.MANIFESTS.package));
});

test('the manifest version is x.y.z', () => {
  const xml = fs.readFileSync(path.join(release.ROOT, release.MANIFESTS.package), 'utf8');
  assert.match(release.manifestVersion(xml), /^\d+\.\d+\.\d+$/);
});

test('prepare turns Unreleased into a version section', () => {
  const out = release.releaseChangelog('Unreleased  \nNew: a  \n\nv1.0.0 May 2026  \nNew: b\n', '1.1.0', 'June 2026');
  assert.match(out, /^v1\.1\.0 June 2026/);
  assert.match(release.releaseNotes(out, '1.1.0'), /- New: a/);
});

test('prepare keeps an existing section of the version when there is no Unreleased', () => {
  const text = 'v1.1.0 December 2026  \nNew: a  \n\nv1.0.0 May 2026  \nNew: b\n';
  assert.strictEqual(release.releaseChangelog(text, '1.1.0', 'June 2026'), text);
});

test('prepare fails without Unreleased and without a section of the version', () => {
  assert.throws(() => release.releaseChangelog('v1.0.0 May 2026  \nNew: b\n', '1.1.0', 'June 2026'), /no "Unreleased" section/);
  assert.throws(() => release.releaseChangelog('v1.1.0 May 2026  \n\nv1.0.0 May 2026  \nNew: b\n', '1.1.0', 'June 2026'), /empty/);
});

test('update entry has the package element, sha256 and download url', () => {
  const xml = release.addUpdate('<?xml version="1.0"?>\n<updates>\n</updates>\n', '1.0.0', 'a'.repeat(64));
  assert.match(xml, /<element>pkg_joomgarticle<\/element>/);
  assert.match(xml, /<sha256>a{64}<\/sha256>/);
  assert.ok(xml.includes(`/releases/download/v1.0.0/pkg_joomgarticle-1.0.0.zip`));
});

test('zip writes a readable archive', () => {
  const z = release.zip([['a.txt', Buffer.from('hello')]]);
  assert.strictEqual(z.readUInt32LE(0), 0x04034b50);
});
