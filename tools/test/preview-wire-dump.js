/**
 * Print, as JSON, every {{join}} and {{table}} line tools/preview/tag-string-preview.html labels
 * Current or Legacy. preview-wire-test.php runs this and parses them.
 */
const fs = require('fs'), vm = require('vm'), path = require('path');
const html = fs.readFileSync(path.join(__dirname, '../preview/tag-string-preview.html'), 'utf8');
const code = [...html.matchAll(/<script>([\s\S]*?)<\/script>/g)].map(m => m[1]).join('\n');

// A DOM that accepts anything, so the page's script loads without a browser.
const el = () => new Proxy(function () {}, {
	get: (t, k) => k === Symbol.toPrimitive ? () => '' : k === 'forEach' ? () => {} : k === 'length' ? 0
		: k in t && k !== 'name' ? t[k] : (t[k] = el()),
	set: (t, k, v) => { t[k] = v; return true; },
	apply: () => el(),
});
const ctx = vm.createContext({ document: el(), window: el(), localStorage: el(), location: el(), console, setTimeout: () => {} });

// The same four ways renderPerms() builds a row. A When-encodings row is never labeled Current.
vm.runInContext(code + `
;globalThis.out = [];
for (const g of SCENARIO_GROUPS) for (const sc of g.scenarios) {
	if (sc.heading || sc.subheading || g.whenEnc) continue;
	const at = g.path.join(' / ') + ' / ' + sc.label;
	const lines = g.styleEnc
		? styleEncsFor(sc).filter(e => e.cls === 'perm-current').map(e => ({ label:'Current', str: withShippedGrammar(() => buildStyleEncTag(e, g, sc)) }))
		: g.isContrast
			? buildContrastVariants(g, sc).filter(v => !v.missing)
			: [{ label:'Current', str: buildPermTag(g, sc) }];
	for (const v of lines) if ((v.label === 'Current' || v.label === 'Legacy') && /^\\{\\{(join|table)\\b/.test(v.str)) out.push({ at: at + ' (' + v.label + ')', str: v.str });
}`, ctx);
process.stdout.write(JSON.stringify(ctx.out));
