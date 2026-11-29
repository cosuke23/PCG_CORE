"""Record narration lines with Kokoro-82M (voice af_heart, Apache-2.0).

    python kokoro_say.py LINES_JSON            # writes <key>.wav next to it + durations.json
    python kokoro_say.py --mix PLAN_JSON OUT_WAV   # place recordings on one track (build_video.js)

Model files (kokoro-v1.0.onnx, voices-v1.0.bin) come from the kokoro-onnx GitHub releases
(model-files-v1.0); point KOKORO_DIR at the folder that holds them. Needs: pip install
kokoro-onnx soundfile. KOKORO_SPEED (default 1.0) sets the pace. Lines already recorded with
the same text and speed are skipped.
"""
import hashlib
import json
import os
import re
import sys

import numpy as np
import soundfile as sf

SR = 24000


def safe(key):
    return re.sub(r'[^A-Za-z0-9._-]+', '_', key)


def record(lines_path):
    from kokoro_onnx import Kokoro

    folder = os.path.dirname(os.path.abspath(lines_path))
    lines = json.load(open(lines_path, encoding='utf-8'))
    model_dir = os.environ.get('KOKORO_DIR', '.')
    tts = Kokoro(os.path.join(model_dir, 'kokoro-v1.0.onnx'), os.path.join(model_dir, 'voices-v1.0.bin'))
    durations_path = os.path.join(folder, 'durations.json')
    old = json.load(open(durations_path)) if os.path.exists(durations_path) else {}
    durations = {}
    for i, (key, text) in enumerate(lines.items(), 1):
        wav = os.path.join(folder, safe(key) + '.wav')
        speed = float(os.environ.get('KOKORO_SPEED', '1.0'))
        digest = hashlib.sha1(f'{speed}|{text}'.encode('utf-8')).hexdigest()
        if os.path.exists(wav) and old.get(key, {}).get('sha1') == digest:
            durations[key] = old[key]
            continue
        samples, sr = tts.create(text, voice='af_heart', speed=speed, lang='en-us')
        sf.write(wav, samples, sr)
        durations[key] = {'file': os.path.basename(wav), 'seconds': round(len(samples) / sr, 3), 'sha1': digest}
        print(f'{i}/{len(lines)} {key} {durations[key]["seconds"]}s', flush=True)
    json.dump(durations, open(durations_path, 'w'), indent=1)
    print('durations ->', durations_path)


def mix(plan_path, out_wav):
    plan = json.load(open(plan_path))
    track = np.zeros(int((plan['length'] + 1) * SR), dtype=np.float32)
    for item in plan['items']:
        data, sr = sf.read(item['file'], dtype='float32')
        if data.ndim > 1:
            data = data.mean(axis=1)
        start = int(item['at'] * SR)
        end = min(len(track), start + len(data))
        track[start:end] += data[:end - start]
    peak = float(np.abs(track).max()) or 1.0
    if peak > 0.98:
        track *= 0.98 / peak
    sf.write(out_wav, track, SR)
    print('voice track ->', out_wav)


if __name__ == '__main__':
    if sys.argv[1] == '--mix':
        mix(sys.argv[2], sys.argv[3])
    else:
        record(sys.argv[1])
