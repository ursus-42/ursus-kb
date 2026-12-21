// Sprachen für Codeblöcke (Änderungswunsch 15): gleiche Liste im Editor (lowlight) und in der Leseansicht (highlight.js).
// Bezeichnungen müssen zu Domain\Markdown::CODE_LANGS passen.
import bash from 'highlight.js/lib/languages/bash';
import powershell from 'highlight.js/lib/languages/powershell';
import dos from 'highlight.js/lib/languages/dos';
import sql from 'highlight.js/lib/languages/sql';
import json from 'highlight.js/lib/languages/json';
import xml from 'highlight.js/lib/languages/xml';
import php from 'highlight.js/lib/languages/php';
import javascript from 'highlight.js/lib/languages/javascript';
import python from 'highlight.js/lib/languages/python';
import ini from 'highlight.js/lib/languages/ini';
import yaml from 'highlight.js/lib/languages/yaml';
import plaintext from 'highlight.js/lib/languages/plaintext';

export const GRAMMARS = { powershell, cmd: dos, bash, sql, json, xml, php, javascript, python, ini, yaml, plaintext };
export const LANGS = {
  powershell: 'PowerShell', cmd: 'Eingabeaufforderung', bash: 'Bash', sql: 'SQL', json: 'JSON', xml: 'HTML/XML',
  php: 'PHP', javascript: 'JavaScript', python: 'Python', ini: 'INI', yaml: 'YAML', plaintext: 'Text',
};
export const ALIASES = {
  powershell: ['ps', 'ps1', 'pwsh'], cmd: ['bat', 'batch', 'dos'], bash: ['sh', 'shell', 'zsh', 'console'], xml: ['html'],
  javascript: ['js'], yaml: ['yml'], plaintext: ['text', 'txt'],
};
/** Kanonischer Name zu einer Angabe aus dem Markdown (oder null) */
export function canonical(lang) {
  const l = String(lang || '').toLowerCase();
  if (LANGS[l]) { return l; }
  for (const k of Object.keys(ALIASES)) { if (ALIASES[k].includes(l)) { return k; } }
  return null;
}
