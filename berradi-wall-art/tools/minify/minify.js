/*
 * Release step: minify the site's own CSS and JavaScript inside the package (sources stay readable in the repo).
 * Usage: node tools/minify/minify.js <package>/public/assets
 * Needs terser and csso (npm install in tools/minify, or NODE_PATH pointing to them). Safe settings only:
 * CSS keeps the rule order (no restructuring), JS keeps top-level and global names.
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { minify } = require('terser');
const csso = require('csso');

const root = process.argv[2];
if (!root || !fs.existsSync(root)) { console.error('usage: node minify.js <assets dir>'); process.exit(2); }

(async () => {
    let before = 0, after = 0;
    for (const dir of ['css', 'js']) {
        const abs = path.join(root, dir);
        if (!fs.existsSync(abs)) continue;
        for (const name of fs.readdirSync(abs)) {
            if (name.endsWith('.min.js') || name.endsWith('.min.css')) continue;
            const file = path.join(abs, name);
            const src = fs.readFileSync(file, 'utf8');
            let out;
            if (name.endsWith('.css')) {
                out = csso.minify(src, { restructure: false, comments: false }).css;
            } else if (name.endsWith('.js')) {
                const r = await minify(src, { compress: { passes: 2 }, mangle: { toplevel: false }, format: { comments: false }, ecma: 2017 });
                out = r.code;
            } else continue;
            if (!out || out.length === 0) throw new Error('empty output for ' + name);
            fs.writeFileSync(file, out);
            before += src.length; after += out.length;
            console.log(`  ${dir}/${name}: ${(src.length / 1024).toFixed(0)} KB -> ${(out.length / 1024).toFixed(0)} KB`);
        }
    }
    console.log(`  total: ${(before / 1024).toFixed(0)} KB -> ${(after / 1024).toFixed(0)} KB`);
})().catch((e) => { console.error(e.message); process.exit(1); });
