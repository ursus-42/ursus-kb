// Leseansicht: Codeblöcke farbig hervorheben (highlight.js, BSD-3-Clause). Bündel: public/assets/vendor/editor/highlight.bundle.js
import hljs from 'highlight.js/lib/core';
import { GRAMMARS, ALIASES, LANGS, canonical } from './languages.js';

for (const [name, g] of Object.entries(GRAMMARS)) { hljs.registerLanguage(name, g); }
for (const [name, a] of Object.entries(ALIASES)) { hljs.registerAliases(a, { languageName: name }); }

export { LANGS, canonical };
export function highlightAll(root) {
  (root || document).querySelectorAll('pre code[class*="language-"]').forEach((el) => {
    const m = el.className.match(/language-([\w-]+)/);
    const lang = m && canonical(m[1]);
    if (!lang || lang === 'plaintext' || el.dataset.hl) { return; }
    el.innerHTML = hljs.highlight(el.textContent, { language: lang, ignoreIllegals: true }).value;
    el.classList.add('hljs');
    el.dataset.hl = '1';
  });
}
