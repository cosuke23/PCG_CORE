// Narration lines for the walkthrough video: one per step (from script.js), one per
// title card and the opening and closing words, with spellings that Kokoro reads
// the way people say them (S-O-I, H-R-M-I-S, E-T-E …).
//
//   node tools/walkthrough/voice_lines.js OUT_DIR   ->  OUT_DIR/video/voice/lines.json
//
// Then: python tools/walkthrough/kokoro_say.py OUT_DIR/video/voice/lines.json (see README).
const fs = require('fs');
const path = require('path');
const script = require('./script');

const OUT = path.resolve(process.argv[2] || 'walkthrough-out');
const DIR = path.join(OUT, 'video', 'voice');
fs.mkdirSync(DIR, { recursive: true });

const { say } = require('./say');

// VOICE_SHORT=1 (shorter film): a step keeps its first and last sentence, which say
// what the screen is and what to select
const sentences = t => String(t).replace(/\s*\n\s*/g, ' ').match(/[^.!?]+[.!?]+["”]?|[^.!?]+$/g) || [];
const shorten = t => { const s = sentences(t).map(x => x.trim()); return s.length > 2 ? `${s[0]} ${s[s.length - 1]}` : s.join(' '); };
const lines = {};
for (const [key, text] of Object.entries(script)) {
  if (/^(S\d|M-)/.test(key) && String(text).trim()) lines[key] = say(process.env.VOICE_SHORT ? shorten(text) : text);
}

// title cards: the first card of a part reads the part's introduction, later cards their workflow name
const cardIntro = {
  9: 'Last workflow: re-enlistment. We\'ll see who is due, how to filter the list, open a person\'s page and export the list.',
};
for (const [, sec] of fs.readFileSync(path.join(__dirname, 'capture.js'), 'utf8').matchAll(/S\('([^']+)', '[^']+'/g)) {
  const intro = cardIntro[sec] || script['div' + sec];
  if (intro) lines['card:' + sec] = say(intro);
}
for (const [, wf] of fs.readFileSync(path.join(__dirname, 'capture.js'), 'utf8').matchAll(/S\('[^']+', '([^']+)'/g)) {
  lines['wf:' + wf] = say(wf.replace(/\(([^)]+)\)/, ', by the $1') + '.');
}
lines.intro = say('Welcome. This is a complete walkthrough of PCG HRMIS, recorded live on the development copy with sample data. '
  + 'We start on the landing pages, register a new member, and follow every role: the member, the unit checker, HR and the administrators, up to re-enlistment.');
lines.outro = say('That\'s PCG HRMIS from end to end. Every step you saw was done live in the system. Thank you for watching.');

fs.writeFileSync(path.join(DIR, 'lines.json'), JSON.stringify(lines, null, 1));
console.log(`${Object.keys(lines).length} lines -> ${path.join(DIR, 'lines.json')}`);
