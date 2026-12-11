'use strict';

const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const release = require('../../tools/release.js');

test('sources.json matches the package manifest', () => {
  const xml = fs.readFileSync(path.join(release.ROOT, 'pkg_joomgalleryarticle.xml'), 'utf8');
  const listed = [...xml.matchAll(/<file [^>]*>([^<]+\.zip)<\/file>/g)].map((m) => m[1]).sort();
  assert.deepStrictEqual(release.SOURCES.map((c) => c.file).sort(), listed);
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

test('update entry has the package element, sha256 and download url', () => {
  const xml = release.addUpdate('<?xml version="1.0"?>\n<updates>\n</updates>\n', '1.0.0', 'a'.repeat(64));
  assert.match(xml, /<element>pkg_joomgalleryarticle<\/element>/);
  assert.match(xml, /<sha256>a{64}<\/sha256>/);
  assert.ok(xml.includes(`/releases/download/v1.0.0/pkg_joomgalleryarticle-1.0.0.zip`));
});

test('localZip picks the newest matching zip', () => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'jgap-'));
  const c = release.SOURCES.find((s) => s.element === 'joomgallery');
  for (const n of ['plg_content_joomgallery_1.2.0.zip', 'plg_content_joomgallery_1.10.0.zip', 'other.zip']) {
    fs.writeFileSync(path.join(dir, n), '');
  }
  assert.strictEqual(path.basename(release.localZip(dir, c)), 'plg_content_joomgallery_1.10.0.zip');
});

test('zip writes a readable archive', () => {
  const z = release.zip([['a.txt', Buffer.from('hello')]]);
  assert.strictEqual(z.readUInt32LE(0), 0x04034b50);
});
