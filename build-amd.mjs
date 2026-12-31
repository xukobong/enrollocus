// One-off AMD build helper for local_enrollocus.
//
// Moodle loads dashboard JS from amd/build/<component>.min.js (or .js when JS
// caching is off) as an AMD module; it never serves amd/src. Without a Grunt
// toolchain on this machine, this script performs the same essential
// transformation Moodle's grunt amd task does: convert the ES module's import
// statements into an AMD define() dependency list and wrap the body.
//
// Usage: node build-amd.mjs
import fs from 'fs';
import path from 'path';
import {fileURLToPath} from 'url';

const pluginRoot = path.dirname(fileURLToPath(import.meta.url));
const srcPath = path.join(pluginRoot, 'amd/src/dashboard.js');
const buildDir = path.join(pluginRoot, 'amd/build');

let body = fs.readFileSync(srcPath, 'utf8').replace(/\r\n/g, '\n');

const deps = [];
const params = [];
const named = [];

// Collect imports (default and named), then strip them from the body.
const importRe = /^import\s+(?:([A-Za-z_$][\w$]*)|\{([^}]+)\})\s+from\s+'([^']+)';?\s*$/gm;
body = body.replace(importRe, (m, defaultName, nameList, module) => {
    deps.push(module);
    if (defaultName) {
        params.push(defaultName);
    } else {
        const param = module.split('/').pop().replace(/[^a-z0-9]/gi, '') + 'Mod';
        params.push(param);
        nameList.split(',').map((s) => s.trim()).filter(Boolean).forEach((n) => named.push([n, param]));
    }
    return '';
});

// Rewrite named-import usages to <param>.<name>.
named.forEach(([name, param]) => {
    body = body.replace(new RegExp('\\b' + name + '\\b', 'g'), param + '.' + name);
});

// Strip the export keyword; the module returns its public API instead.
body = body.replace(/^export\s+const\s+init\s*=/m, 'const init =');
body = body.trimEnd() + '\n\n    return {\n        init: init\n    };\n});\n';

const out = 'define(' + JSON.stringify(deps) + ', function(' + params.join(', ') + ') {\n' + body;

fs.mkdirSync(buildDir, {recursive: true});
// Moodle serves <name>.min.js when $CFG->cachejs is on and <name>.js when off;
// write both so the module loads in either configuration.
fs.writeFileSync(path.join(buildDir, 'dashboard.min.js'), out);
fs.writeFileSync(path.join(buildDir, 'dashboard.js'), out);

console.log('deps: ' + deps.join(', '));
console.log('params: ' + params.join(', '));
console.log('written: amd/build/dashboard.js, amd/build/dashboard.min.js');
