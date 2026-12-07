// Cut the walkthrough recordings into one film (MP4, 1920x1080, 30 fps) with a title
// card before every workflow, and write its chapters.
//
//   WALKTHROUGH_VIDEO=1 node tools/walkthrough/capture.js OUT_DIR
//   node tools/walkthrough/build_video.js OUT_DIR
//
// capture.js records every browser page and notes when each step ends (after its caption
// was on screen) and which long waits to drop. Each step's footage runs from the end of
// the previous step to the end of this one, taken from the page the step was on. Needs
// ffmpeg and ffprobe; the title cards use the DejaVu fonts.
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const OUT = path.resolve(process.argv[2] || 'walkthrough-out');
const DIR = path.join(OUT, 'video');
const T = JSON.parse(fs.readFileSync(path.join(DIR, 'timeline.json'), 'utf8'));
// per-role films (film.js) bring their own titles and file names in video/film.json
const FILM = fs.existsSync(path.join(DIR, 'film.json')) ? JSON.parse(fs.readFileSync(path.join(DIR, 'film.json'), 'utf8')) : null;
const WORK = path.join(DIR, 'parts');
fs.rmSync(WORK, { recursive: true, force: true });
fs.mkdirSync(WORK, { recursive: true });

const W = 1920, H = 1080, FPS = 30, BG = '0x070b18';
const FONT = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
const BOLD = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
const VOICE_DIR = path.join(DIR, 'voice');
const VOICE = fs.existsSync(path.join(VOICE_DIR, 'durations.json')) ? JSON.parse(fs.readFileSync(path.join(VOICE_DIR, 'durations.json'), 'utf8')) : null;
const voiceFile = key => VOICE && VOICE[key] ? path.join(VOICE_DIR, VOICE[key].file) : null;
const voiceSeconds = key => VOICE && VOICE[key] ? VOICE[key].seconds : 0;
const SPOKEN = [];   // { file, at } on the final film's clock
const ACTION_SPEED = Math.max(1, Number(process.env.WALKTHROUGH_ACTION_SPEED || 1));
const ENC = ['-c:v', 'libx264', '-preset', 'veryfast', '-crf', '22', '-pix_fmt', 'yuv420p', '-r', String(FPS), '-an'];

const ff = args => execFileSync('ffmpeg', ['-hide_banner', '-loglevel', 'error', '-y', ...args], { stdio: 'inherit' });
const duration = f => parseFloat(execFileSync('ffprobe', ['-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', f]).toString());

// keep [from, to] minus the long waits
function minusPauses(from, to) {
  let parts = [[from, to]];
  for (const [a, b] of T.pauses) {
    parts = parts.flatMap(([x, y]) => (b <= x || a >= y) ? [[x, y]] : [[x, Math.min(a, y)], [Math.max(b, x), y]].filter(([p, q]) => q - p > 300));
  }
  return parts;
}

// 1. footage pieces, one or more per step
const pages = Object.fromEntries(T.pages.map(p => [p.idx, p]));
const marks = [...T.marks].sort((a, b) => a.t - b.t);
const items = [];   // { type: 'card'|'clip', ... }
let prevEnd = 0, prevGroup = '';
const seenSections = new Set();
marks.forEach((m, i) => {
  const pg = pages[m.page];
  if (!pg || !pg.path || !fs.existsSync(pg.path)) return;
  const group = `${m.section}|${m.workflow}`;
  if (group !== prevGroup) {
    const voice = seenSections.has(m.section) ? 'wf:' + m.workflow : 'card:' + m.section;
    seenSections.add(m.section);
    items.push({ type: 'card', section: m.section, workflow: m.workflow, role: m.role, voice });
    prevGroup = group;
  }
  const from = Math.max(prevEnd, pg.start);
  for (const [a, b] of minusPauses(from, m.t)) {
    const last = items[items.length - 1];
    if (last.type === 'clip' && last.page === m.page && Math.abs(last.to - a) < 50) last.to = b;
    else items.push({ type: 'clip', page: m.page, from: a, to: b, step: m.id });
  }
  prevEnd = m.t;
});

// 2. render
function card(file, title, sub, note, seconds = 3.2) {
  const t1 = path.join(WORK, path.basename(file) + '.t1'), t2 = t1.replace('.t1', '.t2'), t3 = t1.replace('.t1', '.t3');
  fs.writeFileSync(t1, title); fs.writeFileSync(t2, sub); fs.writeFileSync(t3, note);
  const vf = [
    `drawbox=x=0:y=ih-14:w=iw*0.46:h=14:color=0x0038a8:t=fill`,
    `drawbox=x=iw*0.46:y=ih-14:w=iw*0.46:h=14:color=0xce1126:t=fill`,
    `drawbox=x=iw*0.92:y=ih-14:w=iw*0.08:h=14:color=0xfcd116:t=fill`,
    `drawtext=fontfile=${FONT}:textfile=${t3}:fontcolor=0xfcd116:fontsize=30:x=(w-text_w)/2:y=h/2-150`,
    `drawtext=fontfile=${BOLD}:textfile=${t1}:fontcolor=white:fontsize=72:x=(w-text_w)/2:y=h/2-80`,
    `drawtext=fontfile=${FONT}:textfile=${t2}:fontcolor=0xb3bdd0:fontsize=34:x=(w-text_w)/2:y=h/2+30`,
    `fade=t=in:st=0:d=0.4`, `fade=t=out:st=${seconds - 0.4}:d=0.4`,
  ].join(',');
  ff(['-f', 'lavfi', '-i', `color=c=${BG}:s=${W}x${H}:d=${seconds}:r=${FPS}`, '-vf', vf, ...ENC, file]);
}

const files = [];
const chapters = [];
let clock = 0, n = 0;
const speak = (key, at) => { const f = voiceFile(key); if (f) SPOKEN.push({ file: f, at }); };
const cardSeconds = (key, min) => Math.max(min, voiceSeconds(key) + 1.3);
const add = (file, label) => { const d = duration(file); if (label) chapters.push({ start: clock, title: label }); files.push(file); clock += d; };

const open = path.join(WORK, `p${String(n++).padStart(3, '0')}.mp4`);
card(open, FILM ? FILM.title : 'PCG HRMIS end-to-end walkthrough', FILM ? FILM.subtitle : 'From the landing page and registration to review, approval and re-enlistment',
  FILM ? FILM.note : 'MEPCOM HRMIS · development copy with sample data', cardSeconds('intro', 4.5));
speak('intro', clock + 0.5);
add(open, 'Introduction');

for (const it of items) {
  const file = path.join(WORK, `p${String(n++).padStart(3, '0')}.mp4`);
  if (it.type === 'card') {
    const label = `${it.workflow}`;
    card(file, label, `Signed in as: ${it.role || 'visitor'}`, it.section === 'M' ? 'On a phone' : `Part ${it.section}`, cardSeconds(it.voice, 3.2));
    speak(it.voice, clock + 0.5);
    add(file, label);
  } else {
    const pg = pages[it.page];
    // WALKTHROUGH_ACTION_SPEED > 1: the footage between captions (typing, page loads) plays faster;
    // each caption's hold, where its line is spoken, stays at normal speed
    const segs = [];
    let cur = it.from;
    const inside = marks.filter(m => m.page === it.page && m.hold != null && m.hold < it.to && m.t > it.from).sort((x, y) => x.hold - y.hold);
    for (const m of inside) {
      const h = Math.max(m.hold, cur), e = Math.min(m.t, it.to);
      if (h > cur) segs.push({ a: cur, b: h, fast: true });
      if (e > h) segs.push({ a: h, b: e, fast: false, mark: m.hold >= it.from ? m : null });
      cur = Math.max(cur, e);
    }
    if (it.to > cur) segs.push({ a: cur, b: it.to, fast: true });
    for (const sg of segs) {
      const from = Math.max(0, (sg.a - pg.start) / 1000), to = (sg.b - pg.start) / 1000;
      if (to - from < 0.3) continue;
      const fast = sg.fast && ACTION_SPEED > 1;
      const part = path.join(WORK, `p${String(n++).padStart(3, '0')}.mp4`);
      ff(['-ss', from.toFixed(3), '-to', to.toFixed(3), '-i', pg.path,
        '-vf', `${fast ? `setpts=PTS/${ACTION_SPEED},` : ''}fps=${FPS},scale=${W}:${H}:force_original_aspect_ratio=decrease,pad=${W}:${H}:(ow-iw)/2:(oh-ih)/2:color=${BG},setsar=1`, ...ENC, part]);
      // each step's line starts as its caption appears
      if (sg.mark) speak(sg.mark.id, clock + 0.25);
      add(part, null);
    }
  }
}

const close = path.join(WORK, `p${String(n++).padStart(3, '0')}.mp4`);
card(close, FILM ? FILM.outroTitle : 'End of the walkthrough', FILM ? FILM.outroSub : 'Every step above was performed live in the HRMIS, nothing was staged', 'MEPCOM HRMIS', cardSeconds('outro', 4));
speak('outro', clock + 0.5);
add(close, 'End');

// 3. join, with chapters in the file
const list = path.join(WORK, 'list.txt');
fs.writeFileSync(list, files.map(f => `file '${f}'`).join('\n'));
const meta = path.join(WORK, 'chapters.ffmeta');
fs.writeFileSync(meta, ';FFMETADATA1\ntitle=' + (FILM ? FILM.title : 'PCG HRMIS end-to-end walkthrough').replace(/[=;#\\\n]/g, ' ') + '\n' + chapters.map((c, i) => {
  const end = i + 1 < chapters.length ? chapters[i + 1].start : clock;
  return `[CHAPTER]\nTIMEBASE=1/1000\nSTART=${Math.round(c.start * 1000)}\nEND=${Math.round(end * 1000)}\ntitle=${c.title.replace(/[=;#\\\n]/g, ' ')}`;
}).join('\n') + '\n');
const final = path.join(OUT, FILM ? FILM.file : 'PCG_HRMIS_End_to_End_Walkthrough.mp4');
const silent = VOICE ? path.join(WORK, 'silent.mp4') : final;
ff(['-f', 'concat', '-safe', '0', '-i', list, '-i', meta, '-map_metadata', '1', '-map_chapters', '1', '-c', 'copy', '-movflags', '+faststart', silent]);
if (VOICE) {
  // one voice track (kokoro_say.py --mix), then the film with its narration
  const plan = path.join(WORK, 'voice-plan.json'), track = path.join(WORK, 'voice.wav');
  fs.writeFileSync(plan, JSON.stringify({ length: clock, items: SPOKEN }));
  execFileSync(process.env.KOKORO_PYTHON || 'python3', [path.join(__dirname, 'kokoro_say.py'), '--mix', plan, track], { stdio: 'inherit' });
  ff(['-i', silent, '-i', track, '-map', '0:v', '-map', '1:a', '-map_metadata', '0', '-map_chapters', '0', '-c:v', 'copy', '-c:a', 'aac', '-b:a', '160k', '-t', clock.toFixed(3), '-movflags', '+faststart', final]);
  console.log(`narration: ${SPOKEN.length} lines`);
}

const mmss = s => `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(Math.floor(s % 60)).padStart(2, '0')}`;
const txt = chapters.map(c => `${mmss(c.start)}  ${c.title}`).join('\n') + `\n\nLength ${mmss(clock)}\n`;
fs.writeFileSync(path.join(OUT, FILM ? FILM.chapters : 'PCG_HRMIS_Walkthrough_chapters.txt'), txt);
console.log(final + '\n' + txt);
