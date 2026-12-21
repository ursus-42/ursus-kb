/*
 * ursus-kb – normaler Editor (WYSIWYG) auf Basis von TipTap, gespeichert wird Markdown.
 * Eigene Knoten: Hinweiskasten (> [!TIPP] …) und Baustein ({{include:schluessel}}).
 * Die Markdown-Ausgabe passt zum Darsteller der App (Parsedown): Zeilenumbruch = zwei Leerzeichen,
 * Tabellen immer als Markdown-Tabelle (Zellen einzeilig), kein HTML.
 */
import { Editor, Node, Mark, mergeAttributes } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import { Table, TableRow, TableHeader, TableCell } from '@tiptap/extension-table';
import HardBreak from '@tiptap/extension-hard-break';
import { Markdown } from 'tiptap-markdown';
import { MarkdownSerializerState } from 'prosemirror-markdown';
import CodeBlockLowlight from '@tiptap/extension-code-block-lowlight';
import { createLowlight } from 'lowlight';
import { GRAMMARS, ALIASES, LANGS, canonical } from './languages.js';

// Codeblock wie Kommandozeile (Änderungswunsch 15): Hervorhebung mit lowlight, Sprache als Kopfzeile, Tab rückt ein
const lowlight = createLowlight();
lowlight.register(GRAMMARS);
lowlight.registerAlias(ALIASES);
export { LANGS, canonical };
const KbCodeBlock = CodeBlockLowlight.extend({
  addKeyboardShortcuts() {
    const parent = this.parent ? this.parent() : {};
    return {
      ...parent,
      // insertContent('    ') würde reine Leerzeichen verschlucken → direkt als Text einfügen
      Tab: ({ editor }) => {
        const { $from, empty } = editor.state.selection;
        if ($from.parent.type !== this.type) { return false; }
        if (empty) { return editor.commands.command(({ tr }) => { tr.insertText(' '.repeat(this.options.tabSize || 4)); return true; }); }
        return parent.Tab ? parent.Tab({ editor }) : false;
      },
    };
  },
  renderHTML({ node, HTMLAttributes }) {
    const lang = canonical(node.attrs.language);
    return ['pre', mergeAttributes(HTMLAttributes, { 'data-label': lang ? LANGS[lang] : 'Code' }),
      ['code', { class: node.attrs.language ? 'language-' + node.attrs.language : null }, 0]];
  },
});

export const KINDS = {
  HINWEIS: 'Hinweis', TIPP: 'Tipp', WICHTIG: 'Wichtig', WARNUNG: 'Warnung', ACHTUNG: 'Achtung',
  NOTE: 'Hinweis', TIP: 'Tipp', IMPORTANT: 'Wichtig', WARNING: 'Warnung', CAUTION: 'Achtung',
};
export const FARBEN = { blau: 'Blau', rot: 'Rot', orange: 'Orange', gruen: 'Grün', grau: 'Grau' };
const FARBE_RE = new RegExp('\\[([^\\[\\]]*?)\\]\\{\\.(' + Object.keys(FARBEN).join('|') + ')\\}', 'g');
const IMGATTR_RE = /^\{([^{}<>\n]{1,80})\}/;
const CALLOUT_RE = /^\[!([A-Za-z]+)\][ \t]*\n?/;
const INCLUDE_RE = /^\{\{include:([a-z0-9][a-z0-9_-]*)\}\}$/;

const Callout = Node.create({
  name: 'callout',
  group: 'block',
  content: 'block+',
  defining: true,
  addAttributes() {
    return { kind: { default: 'HINWEIS', parseHTML: (el) => (el.getAttribute('data-callout') || 'HINWEIS').toUpperCase() } };
  },
  parseHTML() { return [{ tag: 'div[data-callout]' }]; },
  renderHTML({ node, HTMLAttributes }) {
    const k = node.attrs.kind;
    return ['div', mergeAttributes(HTMLAttributes, { 'data-callout': k, class: 'callout callout-' + k.toLowerCase(), 'data-label': KINDS[k] || k }), 0];
  },
  addStorage() {
    return {
      markdown: {
        serialize(state, node) {
          state.wrapBlock('> ', null, node, () => {
            state.write('[!' + node.attrs.kind + ']');
            state.ensureNewLine();
            state.renderContent(node);
          });
        },
        parse: {
          // markdown-it liefert <blockquote><p>[!TIPP]\nText</p></blockquote> → <div data-callout>
          updateDOM(element) {
            element.querySelectorAll('blockquote').forEach((bq) => {
              const p = bq.firstElementChild;
              if (!p || p.tagName !== 'P') { return; }
              const first = p.firstChild;
              if (!first || first.nodeType !== 3) { return; }
              const m = first.textContent.match(CALLOUT_RE);
              if (!m || !KINDS[m[1].toUpperCase()]) { return; }
              first.textContent = first.textContent.slice(m[0].length);
              if (p.firstChild && p.firstChild.nodeName === 'BR') { p.removeChild(p.firstChild); }
              if (!p.textContent.trim() && !p.querySelector('img')) { p.remove(); }
              const div = element.ownerDocument.createElement('div');
              div.setAttribute('data-callout', m[1].toUpperCase());
              while (bq.firstChild) { div.appendChild(bq.firstChild); }
              if (!div.firstChild) { div.appendChild(element.ownerDocument.createElement('p')); }
              bq.replaceWith(div);
            });
          },
        },
      },
    };
  },
  addCommands() {
    return {
      setCallout: (kind) => ({ commands }) => commands.wrapIn(this.name, { kind }),
    };
  },
});

const Include = Node.create({
  name: 'include',
  group: 'block',
  atom: true,
  selectable: true,
  draggable: true,
  addAttributes() {
    return { key: { default: '', parseHTML: (el) => el.getAttribute('data-include') } };
  },
  parseHTML() { return [{ tag: 'div[data-include]' }]; },
  renderHTML({ node }) {
    return ['div', { 'data-include': node.attrs.key, class: 'include-chip', contenteditable: 'false' }, 'Baustein: ' + node.attrs.key];
  },
  addStorage() {
    return {
      markdown: {
        serialize(state, node) {
          state.write('{{include:' + node.attrs.key + '}}');
          state.closeBlock(node);
        },
        parse: {
          updateDOM(element) {
            element.querySelectorAll('p').forEach((p) => {
              const m = p.textContent.trim().match(INCLUDE_RE);
              if (!m || p.children.length) { return; }
              const div = element.ownerDocument.createElement('div');
              div.setAttribute('data-include', m[1]);
              p.replaceWith(div);
            });
          },
        },
      },
    };
  },
  addCommands() {
    return {
      insertInclude: (key) => ({ commands }) => commands.insertContent({ type: this.name, attrs: { key } }),
    };
  },
});

// Zeilenumbruch: Parsedown kennt «zwei Leerzeichen + Zeilenende», nicht den Backslash
const Break = HardBreak.extend({
  addStorage() {
    return {
      markdown: {
        serialize(state, node, parent, index) {
          for (let i = index + 1; i < parent.childCount; i++) {
            if (parent.child(i).type !== node.type) {
              state.write(state.inTable ? ' ' : '  \n');
              return;
            }
          }
        },
        parse: {},
      },
    };
  },
});

// Bild mit Rahmen, Ausrichtung und Breite: ![Text](url){.rahmen .mitte width=480}
function parseImgAttrs(str) {
  const o = { frame: false, align: null, width: null, drawio: false };
  for (const t of str.trim().split(/\s+/)) {
    if (t === '.rahmen') { o.frame = true; } else if (t === '.drawio') { o.drawio = true; } else if (/^\.(links|mitte|rechts)$/.test(t)) { o.align = t.slice(1); } else {
      const m = t.match(/^width=(\d{1,4})$/);
      if (m && +m[1] >= 16) { o.width = Math.min(2000, +m[1]); } else { return null; }
    }
  }
  return o;
}
export function imgSuffix(a) {
  const p = [];
  if (a.drawio) { p.push('.drawio'); }
  if (a.frame) { p.push('.rahmen'); }
  if (a.align) { p.push('.' + a.align); }
  if (a.width) { p.push('width=' + Math.round(a.width)); }
  return p.length ? '{' + p.join(' ') + '}' : '';
}
const KbImage = Image.extend({
  addAttributes() {
    return {
      ...this.parent(),
      width: {
        default: null,
        parseHTML: (el) => { const w = parseInt(el.getAttribute('data-width') || el.getAttribute('width') || '', 10); return w > 0 ? w : null; },
        renderHTML: (a) => (a.width ? { width: Math.round(a.width) } : {}),
      },
      height: { default: null, parseHTML: () => null, renderHTML: () => ({}) },
      frame: {
        default: false,
        parseHTML: (el) => el.getAttribute('data-frame') === '1' || el.classList.contains('img-rahmen'),
        renderHTML: (a) => (a.frame ? { class: 'img-rahmen' } : {}),
      },
      // draw.io-Zeichnung (PNG mit eingebetteter Zeichnung, Änderungswunsch 16)
      drawio: {
        default: false,
        parseHTML: (el) => el.getAttribute('data-drawio') === '1' || el.classList.contains('img-drawio'),
        renderHTML: (a) => (a.drawio ? { 'data-drawio': '1' } : {}),
      },
      align: {
        default: null,
        parseHTML: (el) => el.getAttribute('data-align') || ['links', 'mitte', 'rechts'].find((x) => el.classList.contains('img-' + x)) || null,
        renderHTML: (a) => (a.align ? { class: 'img-' + a.align } : {}),
      },
    };
  },
  addStorage() {
    return {
      markdown: {
        serialize(state, node) {
          const a = node.attrs;
          state.write('![' + state.esc(a.alt || '') + '](' + String(a.src || '').replace(/[()]/g, '\\$&')
            + (a.title ? ' "' + a.title.replace(/"/g, '\\"') + '"' : '') + ')' + imgSuffix(a));
        },
        parse: {
          // markdown-it lässt {…} nach dem Bild als Text stehen → als Attribute ans Bild
          updateDOM(element) {
            element.querySelectorAll('img').forEach((img) => {
              const t = img.nextSibling;
              if (!t || t.nodeType !== 3) { return; }
              const m = t.textContent.match(IMGATTR_RE);
              const o = m && parseImgAttrs(m[1]);
              if (!o) { return; }
              if (o.frame) { img.setAttribute('data-frame', '1'); }
              if (o.drawio) { img.setAttribute('data-drawio', '1'); }
              if (o.align) { img.setAttribute('data-align', o.align); }
              if (o.width) { img.setAttribute('data-width', String(o.width)); }
              t.textContent = t.textContent.slice(m[0].length);
            });
          },
        },
      },
    };
  },
});

// Schriftfarbe aus fester Auswahl: [Text]{.rot}
const Farbe = Mark.create({
  name: 'farbe',
  excludes: 'farbe',
  addAttributes() {
    return {
      color: {
        default: 'rot',
        parseHTML: (el) => el.getAttribute('data-farbe') || ((el.className || '').match(/farbe-([a-z]+)/) || [])[1] || 'rot',
        renderHTML: (a) => ({ 'data-farbe': a.color, class: 'farbe-' + a.color }),
      },
    };
  },
  parseHTML() { return [{ tag: 'span[data-farbe]' }]; },
  renderHTML({ HTMLAttributes }) { return ['span', HTMLAttributes, 0]; },
  addCommands() {
    return {
      setFarbe: (color) => ({ commands }) => (FARBEN[color] ? commands.setMark(this.name, { color }) : commands.unsetMark(this.name)),
      unsetFarbe: () => ({ commands }) => commands.unsetMark(this.name),
    };
  },
  addStorage() {
    return {
      markdown: {
        serialize: { open: '[', close: (_state, mark) => ']{.' + mark.attrs.color + '}', mixable: false, expelEnclosingWhitespace: true },
        parse: {
          updateDOM(element) {
            const parts = element.innerHTML.split(/(<pre[\s\S]*?<\/pre>|<code[\s\S]*?<\/code>)/);
            let changed = false;
            for (let i = 0; i < parts.length; i += 2) {
              for (let k = 0; k < 3; k++) {
                const n = parts[i].replace(FARBE_RE, '<span data-farbe="$2">$1</span>');
                if (n === parts[i]) { break; }
                parts[i] = n; changed = true;
              }
            }
            if (changed) { element.innerHTML = parts.join(''); }
          },
        },
      },
    };
  },
});

// Tabellen immer als Markdown: erste Zeile = Kopf, Zellen einzeilig (mehrere Absätze mit Leerzeichen verbunden)
const MdTable = Table.extend({
  addStorage() {
    return {
      markdown: {
        serialize(state, node) {
          state.inTable = true;
          node.forEach((row, _p, i) => {
            state.write('| ');
            row.forEach((cell, _q, j) => {
              if (j) { state.write(' | '); }
              cell.forEach((child, _r, k) => {
                if (k) { state.write(' '); }
                if (child.isTextblock) { state.renderInline(child); } else { state.text(child.textContent.replace(/\s+/g, ' '), true); }
              });
            });
            state.write(' |');
            state.ensureNewLine();
            if (!i) {
              state.write('| ' + Array.from({ length: row.childCount }).map(() => '---').join(' | ') + ' |');
              state.ensureNewLine();
            }
          });
          state.closeBlock(node);
          state.inTable = false;
        },
        parse: {},
      },
    };
  },
});

// Einfügen aus Word/Outlook: Office-Reste entfernen, Word-Aufzählungen (mso-list) zu echten Listen machen
export function cleanPastedHtml(html) {
  if (!/mso-|urn:schemas-microsoft-com|<o:p|class="?Mso/i.test(html)) { return html; }
  html = html.replace(/<!--\[if[\s\S]*?<!\[endif\]-->/gi, '')
    .replace(/<!\[if !supportLists\]>([\s\S]*?)<!\[endif\]>/gi, (_m, inner) =>
      '<span data-mso-marker="' + inner.replace(/<[^>]+>/g, '').replace(/&nbsp;|\s|"/g, '') + '"></span>')
    .replace(/<\/?o:p[^>]*>/gi, '')
    .replace(/<style[\s\S]*?<\/style>/gi, '');
  const doc = new DOMParser().parseFromString(html, 'text/html');
  const paras = Array.from(doc.body.querySelectorAll('p')).filter((p) => /mso-list:/i.test(p.getAttribute('style') || ''));
  let list = null, last = null;
  for (const p of paras) {
    const mk = p.querySelector('[data-mso-marker]');
    const ordered = mk ? /^(\d+|[a-z]|[ivx]+)[.)]$/i.test(mk.getAttribute('data-mso-marker')) : false;
    if (mk) { mk.remove(); }
    if (!list || last !== p.previousElementSibling || (list.tagName === 'OL') !== ordered) {
      list = doc.createElement(ordered ? 'ol' : 'ul');
      p.parentNode.insertBefore(list, p);
    }
    const li = doc.createElement('li');
    while (p.firstChild) { li.appendChild(p.firstChild); }
    list.appendChild(li);
    p.remove();
    last = list;
  }
  doc.querySelectorAll('[data-mso-marker]').forEach((m) => m.remove());
  doc.body.querySelectorAll('[style]').forEach((el) => el.removeAttribute('style'));
  doc.body.querySelectorAll('[class]').forEach((el) => el.removeAttribute('class'));
  return doc.body.innerHTML;
}

function imageFiles(list) {
  return Array.from(list || []).filter((f) => /^image\/(png|jpe?g|gif|webp)$/.test(f.type));
}

// Ausgabe direkt mit prosemirror-markdown (ohne die Nachbearbeitung von tiptap-markdown, die Fett/Kursiv am Anfang
// von Listenpunkten und Tabellenzellen beschädigt); die Regeln pro Knoten kommen weiterhin aus tiptap-markdown.
function toMarkdown(editor) {
  const ser = editor.storage.markdown.serializer;
  const state = new MarkdownSerializerState(ser.nodes, ser.marks, { hardBreakNodeName: 'hardBreak' });
  state.renderContent(editor.state.doc);
  return state.out.replace(/<(https?:\/\/[^>\s]+)>/g, (m, u) => '<' + u.replace(/\\([_*~\[\]])/g, '$1') + '>');
}

export function create(el, markdown, opts) {
  opts = opts || {};
  const editor = new Editor({
    element: el,
    injectCSS: false, // CSP: keine Inline-Styles; Gestaltung in app.css
    extensions: [
      StarterKit.configure({ hardBreak: false, underline: false, codeBlock: false, link: { openOnClick: false, autolink: true, protocols: ['https', 'http', 'mailto', 'tel', 'sip'] } }),
      Break,
      KbCodeBlock.configure({ lowlight, enableTabIndentation: true, tabSize: 4, defaultLanguage: null }),
      KbImage.configure({ inline: true, resize: { enabled: true, directions: ['bottom-right', 'bottom-left', 'top-right', 'top-left'], minWidth: 40, minHeight: 20, alwaysPreserveAspectRatio: true } }),
      Farbe,
      MdTable.configure({ resizable: false }),
      TableRow, TableHeader, TableCell,
      Callout, Include,
      Markdown.configure({ html: false, tightLists: true, bulletListMarker: '-', linkify: false, breaks: false, transformPastedText: true }),
    ],
    content: markdown || '',
    editorProps: {
      transformPastedHTML: cleanPastedHtml,
      // Screenshots und Bilder per Strg+V oder Ziehen: hochladen und an der Stelle einfügen
      handlePaste(view, event) {
        const files = imageFiles(event.clipboardData && event.clipboardData.files);
        if (!files.length || !opts.upload) { return false; }
        event.preventDefault();
        files.forEach((f) => opts.upload(f).then((img) => { if (img) { editor.chain().focus().setImage({ src: img.src, alt: img.alt }).run(); } }));
        return true;
      },
      handleDrop(view, event, _slice, moved) {
        const files = imageFiles(event.dataTransfer && event.dataTransfer.files);
        if (moved || !files.length || !opts.upload) { return false; }
        event.preventDefault();
        const at = view.posAtCoords({ left: event.clientX, top: event.clientY });
        files.forEach((f) => opts.upload(f).then((img) => {
          if (!img) { return; }
          const pos = at ? at.pos : editor.state.selection.to;
          editor.chain().focus().insertContentAt(pos, { type: 'image', attrs: { src: img.src, alt: img.alt } }).run();
        }));
        return true;
      },
    },
    onUpdate: () => { if (opts.onChange) { opts.onChange(); } },
  });
  return {
    editor,
    getMarkdown: () => toMarkdown(editor),
    // Umschalten aus der Markdown-Ansicht: nicht in den Verlauf (Rückgängig soll nicht den ganzen Inhalt ersetzen)
    setMarkdown: (md) => editor.chain().command(({ tr }) => { tr.setMeta('addToHistory', false); return true; })
      .setContent(md || '', { emitUpdate: false }).run(),
    destroy: () => editor.destroy(),
  };
}
