// Insert a text file's lines after a uniquely matching anchor line, keeping the file's own line endings.
//
// The Edit tool needs an exact old string, and a tab-indented fixture (blocks.php, seed.php, manifest.php)
// hides its indent depth. This anchors on any substring of one line instead. The working tree is CRLF
// and the index LF, so a rewrite that changes the endings fills the diff with churn.
//
// usage: node tools/debug/insert-after.js <file> <anchorSubstring> <offsetLines> <textFile> [expectedTrimmedLine]
//   offsetLines  0 inserts right after the anchor line; 2 after the line two below it.
//   expectedTrimmedLine  the trimmed text the line at the insert point must hold, or nothing is written.
// Refuses an anchor that matches no line or more than one.
const fs = require('fs');
const [file, anchor, offset, textFile, expect] = process.argv.slice(2);
const raw = fs.readFileSync(file, 'utf8');
const eol = raw.includes('\r\n') ? '\r\n' : '\n';
const lines = raw.split(eol);
const hits = lines.map((l, i) => (l.includes(anchor) ? i : -1)).filter(i => i >= 0);
if (hits.length !== 1) { console.error('anchor hits: ' + hits.length); process.exit(1); }
const at = hits[0] + Number(offset);
if (expect !== undefined && lines[at].trim() !== expect) { console.error('line at insert point is: ' + JSON.stringify(lines[at]) + ' expected ' + JSON.stringify(expect)); process.exit(1); }
const add = fs.readFileSync(textFile, 'utf8').replace(/\r\n/g, '\n').replace(/\n$/, '').split('\n');
lines.splice(at + 1, 0, ...add);
fs.writeFileSync(file, lines.join(eol));
console.log('inserted ' + add.length + ' lines after line ' + (at + 1));
