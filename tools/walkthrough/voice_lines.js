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

// how a word is said (TTS only; the captions keep the real spelling)
const SAY = [
  [/\bPCG HRMIS\b/g, 'P C G, H R M I S'], [/\bMEPCOM HRMIS\b/g, 'M E P C O M, H R M I S'], [/\bHRMIS\b/g, 'H R M I S'],
  [/\bSOIs\b/g, 'S O Is'], [/\bSOI\b/g, 'S O I'], [/\bETE\b/g, 'E T E'], [/\bPCG\b/g, 'P C G'], [/\bCSV\b/g, 'C S V'],
  [/\bNBI\b/g, 'N B I'], [/\bPFT\b/g, 'P F T'], [/\bMEPTDI\b/g, 'MEP T D I'], [/\bMEPCOM\b/g, 'M E P C O M'], [/\bHR\b/g, 'H R'],
  [/\bM1\b/g, 'M one'], [/\bOSAERT\b/g, 'O-sert'], [/\bNHQ\b/g, 'N H Q'], [/\bLMS\b/g, 'L M S'], [/\bPDF\b/g, 'P D F'],
  [/\bOFR\b/g, 'O F R'], [/\bNOPER\b/g, 'no-per'], [/\bMSSC\b/g, 'M S S C'], [/\bMARSLEC\b/g, 'MARS-lec'], [/\b201\b/g, 'two-oh-one'],
  [/2×2/g, 'two by two'], [/\/unit\/login/g, 'the unit login page'], [/\/admin\/login/g, 'the admin login page'], [/\/login\b/g, 'the login page'],
  [/\bCG\b/g, 'Coast Guard'], [/\be\.g\./g, 'for example'], [/…/g, '.'], [/[“”"]/g, ''], [/\s*\n\s*/g, ' '], [/\s+,/g, ','],
];
const say = t => SAY.reduce((s, [re, to]) => s.replace(re, to), String(t || '')).trim();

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
