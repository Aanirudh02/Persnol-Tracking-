"""
Builds the LinkedIn video from real screen recordings of the demo app. It draws no app screens itself: the only
things it draws are the title cards (intro, tech stack, closing), the small scene labels and the captions.

    1. Record the 'clip' scenes of scenes.json into demo/linkedin/clips/<id>.webm|mp4|mkv|mov
       (record_scenes.py does it from the running demo app, or record them yourself).
       An optional clips/<id>.start holds the seconds to skip at the start (page loading).
    2. Optional: one audio file with the voice-over (the captions read in order).
    3. python demo/linkedin/build_video.py [--voiceover path/to/voice.m4a] [--name "Your Name"]

ffmpeg: the FFMPEG environment variable, else ffmpeg on PATH, else the one of the imageio-ffmpeg package.

Each clip is fitted to 1920x1080 and cut (or held on its last frame) to its scene's length, so the captions stay
in step. Output, in demo/linkedin/output/:
    lifetracker-linkedin-demo.mp4   captions burned in, readable without sound
    lifetracker-linkedin-demo.srt   the same captions as a file, to upload to LinkedIn as well
"""

import argparse
import json
import os
import shutil
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
WIDTH, HEIGHT, FPS = 1920, 1080, 30
BACKGROUND = '0x0f172a'
FONTS = {'regular': Path('C:/Windows/Fonts/segoeui.ttf'), 'bold': Path('C:/Windows/Fonts/segoeuib.ttf')}
NAME = 'lifetracker-linkedin-demo'
CAPTION_GAP = 0.35  # seconds without a caption at the end of a scene, over the fade


def ffmpeg_binary() -> str:
    found = os.environ.get('FFMPEG') or shutil.which('ffmpeg')
    if not found:
        try:
            import imageio_ffmpeg
            found = imageio_ffmpeg.get_ffmpeg_exe()
        except ImportError:
            sys.exit('ffmpeg not found: set FFMPEG, put ffmpeg on PATH, or pip install imageio-ffmpeg.')
    return found


FFMPEG = ffmpeg_binary()


def run(args: list, cwd: Path) -> None:
    result = subprocess.run([FFMPEG, '-hide_banner', '-loglevel', 'error', *args], cwd=cwd, capture_output=True, text=True)
    if result.returncode != 0:
        sys.exit(f'ffmpeg failed:\n{result.stderr[-3000:]}')


def find_clip(scene_id: str) -> Path:
    for extension in ('.webm', '.mp4', '.mkv', '.mov'):
        clip = HERE / 'clips' / f'{scene_id}{extension}'
        if clip.exists():
            return clip
    sys.exit(f'Missing recording for scene {scene_id}: put it at clips/{scene_id}.webm or .mp4')


def text_file(work: Path, name: str, text: str) -> str:
    (work / name).write_text(text, encoding='utf-8')
    return name


def card(scene: dict, work: Path, out: str, name_line: str | None) -> None:
    footer = scene.get('footer', '')
    if name_line and scene['id'].endswith('closing'):
        footer = f'{name_line} · {footer}' if footer else name_line
    seconds = scene['seconds']
    parts = [
        f"drawtext=fontfile=bold.ttf:textfile={text_file(work, out + '.title.txt', scene['title'])}:fontcolor=white:fontsize=104:x=(w-text_w)/2:y=h/2-170",
        f"drawtext=fontfile=regular.ttf:textfile={text_file(work, out + '.subtitle.txt', scene.get('subtitle', ''))}:fontcolor=0xcbd5e1:fontsize=46:x=(w-text_w)/2:y=h/2-10",
        f"drawtext=fontfile=regular.ttf:textfile={text_file(work, out + '.footer.txt', footer)}:fontcolor=0x94a3b8:fontsize=32:x=(w-text_w)/2:y=h/2+80",
        f'fade=t=in:st=0:d=0.4,fade=t=out:st={seconds - 0.4}:d=0.4',
    ]
    run(['-y', '-f', 'lavfi', '-i', f'color=c={BACKGROUND}:s={WIDTH}x{HEIGHT}:r={FPS}:d={seconds}',
         '-vf', ','.join(parts), '-c:v', 'libx264', '-preset', 'medium', '-crf', '16', '-pix_fmt', 'yuv420p', '-r', str(FPS), out], work)


def clip(scene: dict, work: Path, out: str) -> None:
    seconds = scene['seconds']
    source = find_clip(scene['id'])
    start_file = source.with_suffix('.start')
    skip = float(start_file.read_text().strip()) if start_file.exists() else 0.0
    filters = [
        f'scale={WIDTH}:{HEIGHT}:force_original_aspect_ratio=decrease:flags=lanczos',
        f'pad={WIDTH}:{HEIGHT}:(ow-iw)/2:(oh-ih)/2:color=white',
        f'fps={FPS}',
        f'tpad=stop_mode=clone:stop_duration={seconds}',
        f'trim=duration={seconds}',
        'setpts=PTS-STARTPTS',
    ]
    if scene.get('label'):
        label = text_file(work, out + '.label.txt', scene['label'])
        filters.append(f'drawtext=fontfile=bold.ttf:textfile={label}:fontcolor=white:fontsize=30:box=1:boxcolor=0x4f46e5@0.92:boxborderw=16:x=w-text_w-56:y=h-text_h-240')
    filters.append(f'fade=t=in:st=0:d=0.3,fade=t=out:st={seconds - 0.3}:d=0.3')
    run(['-y', '-i', str(source), '-ss', f'{skip:.2f}', '-an', '-vf', ','.join(filters),
         '-c:v', 'libx264', '-preset', 'medium', '-crf', '16', '-pix_fmt', 'yuv420p', '-r', str(FPS), out], work)


def timestamp(seconds: float) -> str:
    milliseconds = round(seconds * 1000)
    hours, rest = divmod(milliseconds, 3_600_000)
    minutes, rest = divmod(rest, 60_000)
    secs, millis = divmod(rest, 1000)
    return f'{hours:02}:{minutes:02}:{secs:02},{millis:03}'


def timed_captions(scene: dict) -> list:
    """[start, end, text] within the scene. Plain strings share the scene by their length."""
    lines = scene['captions']
    if lines and not isinstance(lines[0], str):
        return lines
    room = scene['seconds'] - CAPTION_GAP
    weights = [len(line) + 12 for line in lines]  # a short line still needs time to be read
    timed, start = [], 0.0
    for line, weight in zip(lines, weights):
        end = start + room * weight / sum(weights)
        timed.append([round(start, 2), round(end, 2), line])
        start = end
    return timed


def captions(scenes: list) -> str:
    blocks, offset, number = [], 0.0, 1
    for scene in scenes:
        for start, end, text in timed_captions(scene):
            blocks.append(f'{number}\n{timestamp(offset + start)} --> {timestamp(offset + end)}\n{text}\n')
            number += 1
        offset += scene['seconds']
    return '\n'.join(blocks)


def main() -> None:
    parser = argparse.ArgumentParser(description='Assemble the LifeTracker LinkedIn video from real recordings.')
    parser.add_argument('--voiceover', type=Path, help='one audio file with the whole voice-over')
    parser.add_argument('--name', help='your name, for the closing card')
    options = parser.parse_args()

    for font in FONTS.values():
        if not font.exists():
            sys.exit(f'Font not found: {font}. Edit FONTS at the top of this file.')

    scenes = json.loads((HERE / 'scenes.json').read_text(encoding='utf-8'))['scenes']
    work = HERE / 'output' / 'work'
    work.mkdir(parents=True, exist_ok=True)
    for kind, font in FONTS.items():
        shutil.copyfile(font, work / f'{kind}.ttf')

    parts = []
    for scene in scenes:
        out = f'{scene["id"]}.mp4'
        print(f'Scene {scene["id"]} ({scene["seconds"]} s)', flush=True)
        if scene['type'] == 'card':
            card(scene, work, out, options.name)
        else:
            clip(scene, work, out)
        parts.append(out)

    (work / 'parts.txt').write_text(''.join(f"file '{part}'\n" for part in parts), encoding='utf-8')
    run(['-y', '-f', 'concat', '-safe', '0', '-i', 'parts.txt', '-c', 'copy', 'joined.mp4'], work)

    srt = captions(scenes)
    (work / 'captions.srt').write_text(srt, encoding='utf-8')
    total = sum(scene['seconds'] for scene in scenes)
    style = 'FontName=Segoe UI,Bold=1,FontSize=17,PrimaryColour=&H00FFFFFF,BackColour=&HB0000000,BorderStyle=4,Outline=0,Shadow=0,MarginV=34'
    audio = (['-i', str(options.voiceover.resolve())] if options.voiceover
             else ['-f', 'lavfi', '-i', 'anullsrc=channel_layout=stereo:sample_rate=48000'])
    run(['-y', '-i', 'joined.mp4', *audio,
         '-vf', f"subtitles=captions.srt:force_style='{style}'",
         '-map', '0:v', '-map', '1:a', '-t', str(total),
         '-c:v', 'libx264', '-preset', 'slow', '-crf', '18', '-pix_fmt', 'yuv420p', '-movflags', '+faststart',
         '-c:a', 'aac', '-b:a', '160k', 'final.mp4'], work)

    output = HERE / 'output'
    shutil.copyfile(work / 'final.mp4', output / f'{NAME}.mp4')
    (output / f'{NAME}.srt').write_text(srt, encoding='utf-8')
    print(f'\nDone ({total} s): {output / (NAME + ".mp4")}\nCaptions file: {output / (NAME + ".srt")}')


if __name__ == '__main__':
    main()
