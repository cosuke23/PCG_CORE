// How words are said by the narrator (Kokoro reads text literally): abbreviations
// spelled out, paths described. Captions keep the real spelling. Shared by
// voice_lines.js (full walkthrough) and film.js (per-role films).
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

module.exports = { SAY, say };
