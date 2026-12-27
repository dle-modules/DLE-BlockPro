import { readFileSync } from 'node:fs';
const version = readFileSync(new URL('./blockpro.xml', import.meta.url), 'utf8').match(
  /<version>([\d.]+)<\/version>/,
)[1];
const root = 'engine/modules/blockpro/';
export default {
  manifest: 'blockpro.xml',
  filename: `BlockPro-${version}.zip`,
  files: [
    'engine/modules/blockpro.php',
    'engine/ajax/blockpro.php',
    'engine/inc/blockpro.php',
    ...[
      'bootstrap.php',
      'LICENSE',
      'src/**/*.php',
      'templates/*.tpl',
      'vendor/autoload.php',
      'vendor/composer/**/*',
      'vendor/fenom/fenom/src/**/*',
      'vendor/fenom/fenom/license.md',
    ].map((path) => root + path),
    ...['helpers.js', 'admin.js', 'admin.css', 'pages.js', 'empty.svg', 'icon.svg'].map(
      (path) => 'public/blockpro/' + path,
    ),
  ],
  transformManifest(xml, { metadata, files }) {
    const icon = 'public/blockpro/icon.svg';
    if (metadata.icon !== icon || !files.includes(icon)) throw Error('Проверьте путь к иконке');
    const svg = readFileSync(new URL(icon, import.meta.url), 'utf8').trim();
    const match =
      /^<svg xmlns="http:\/\/www\.w3\.org\/2000\/svg" viewBox="0 0 48 48">\s*<path fill="#[\da-fA-F]{6}" d="(M[MLHVQZ0-9 .-]+)"\/>\s*<path fill="#[\da-fA-F]{6}" d="(M[MLHVQZ0-9 .-]+)"\/>\s*<\/svg>$/.exec(
        svg,
      );
    if (!match) throw Error('Ожидаются два залитых контура BlockPro');
    const symbol =
      '<symbol viewBox="0 0 48 48" stroke="none"><path fill="currentColor" d="' +
      match[1] +
      match[2] +
      '"/></symbol>';
    if (xml.split("'{blockpro_icon}'").length !== 3) throw Error('Проверьте оба маркера иконки');
    return xml.replaceAll('{blockpro_icon}', symbol);
  },
};
