#!/bin/sh
# Baut public/assets/vendor/editor/editor.bundle.js (TipTap + tiptap-markdown, MIT) aus src.js.
# Versionen sind in package.json fest; Ergebnis wird mitsamt Lizenzhinweis eingecheckt.
set -e
cd "$(dirname "$0")"
npm ci --no-audit --no-fund 2>/dev/null || npm install --no-audit --no-fund
out=../../public/assets/vendor/editor
mkdir -p "$out"
npx esbuild src.js --bundle --minify --format=iife --global-name=KbEditor --target=es2019 --legal-comments=none --outfile="$out/editor.bundle.js"
# Leseansicht: nur highlight.js mit den Sprachen aus languages.js
npx esbuild front.js --bundle --minify --format=iife --global-name=KbCode --target=es2019 --legal-comments=none --outfile="$out/highlight.bundle.js"
node -e '
const fs=require("fs"),p=require("./package.json"),out=[],h=(f)=>require("crypto").createHash("sha256").update(fs.readFileSync(process.argv[1]+"/"+f)).digest("hex");
for (const n of Object.keys(p.dependencies)) { const v=require("./node_modules/"+n+"/package.json").version; out.push(n+" "+v+" ("+(require("./node_modules/"+n+"/package.json").license||"?")+")"); }
fs.writeFileSync(process.argv[1]+"/VERSION.txt","ursus-kb Editor-Bündel\n"+out.join("\n")+"\nweitere: prosemirror-* (MIT), markdown-it (MIT), linkifyjs (MIT)\nsha256 editor.bundle.js "+h("editor.bundle.js")+"\nsha256 highlight.bundle.js "+h("highlight.bundle.js")+"\n");
' "$out"
# Lizenztexte aller ins Bündel eingeflossenen Pakete
node -e '
const fs=require("fs"),path=require("path"),seen=[];
function walk(d){ for (const n of fs.readdirSync(d)) { if (n.startsWith(".")) continue; const p=path.join(d,n);
  if (n.startsWith("@")) { walk(p); continue; } if (/^(esbuild|@esbuild|@types)$/.test(n)||p.includes("@esbuild")||p.includes("@types")) continue;
  const pj=path.join(p,"package.json"); if(!fs.existsSync(pj)) continue; const j=JSON.parse(fs.readFileSync(pj));
  const lf=fs.readdirSync(p).find(f=>/^licen[cs]e/i.test(f)); seen.push("==== "+j.name+" "+j.version+" ("+(j.license||"?")+") ====\n"+(lf?fs.readFileSync(path.join(p,lf),"utf8").trim():"(kein Lizenztext im Paket)")); } }
walk("node_modules"); seen.sort();
fs.writeFileSync(process.argv[1]+"/LICENSES.txt","Lizenzen der Pakete im Editor-Bündel (editor.bundle.js)\n\n"+seen.join("\n\n")+"\n");
' "$out"
cat "$out/VERSION.txt"
