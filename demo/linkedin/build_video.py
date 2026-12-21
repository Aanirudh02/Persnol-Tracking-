"""
Builds the LinkedIn video from YOUR screen recordings of the demo app. It draws no app screens itself:
the only things it draws are the title cards (intro, tech stack, closing), the small labels and the captions.

Needs ffmpeg and ffprobe on PATH (for example: winget install Gyan.FFmpeg).

    1. Record each 'clip' scene of scenes.json from the running demo app (run_demo_app.py), and save it as
       demo/linkedin/clips/<id>.mp4 (or .mkv/.mov/.webm), e.g. clips/02-dashboard.mp4.
    2. Optional: record the voice-over (voiceover script in VIDEO_PLAN.md) as one audio file.
    3. python demo/linkedin/build_video.py [--voiceover path/to/voice.m4a] [--name "Your Name"]

Each clip is fitted to 1920x1080 and cut (or held on its last frame) to its scene's length, so the captions
stay in step. Output, in demo/linkedin/output/:
    expensehub-linkedin-demo.mp4   captions burned in, readable without sound
    expensehub-linkedin-demo.srt   the same captions as a file, to upload to LinkedIn as well
"""

import argparse
import json
import shutil
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
WIDTH, HEIGHT, FPS = 1920, 1080, 30
BACKGROUND = '0x0f172a'
FONTS = {'regular': Path('C:/Windows/Fonts/segoeui.ttf'), 'bold': Path('C:/Windows/Fonts/segoeuib.ttf')}


def run(args: list, cwd: Path) -> None:
    result = subprocess.run(args, cwd=cwd, capture_output=True, text=True)
    if result.returncode != 0:
        sys.exit(f'{args[0]} failed:\n{result.stderr[-3000:]}')


def find_clip(scene_id: str) -> Path:
    for extension in ('.mp4', '.mkv', '.mov', '.webm'):
        clip = HERE / 'clips' / f'{scene_id}{extension}'
        if clip.exists():
            return clip
    sys.exit(f'Missing recording for scene {scene_id}: put it at clips/{scene_id}.mp4')


def text_file(work: Path, name: str, text: str) -> str:
    (work / name).write_text(text, encoding='utf-8')
    return name


def card(scene: dict, work: Path, out: str, name_line: str | None) -> None:
    footer = scene.get('footer', '')
    if name_line and scene['id'].endswith('closing'):
        footer = f'{name_line} · {footer}' if footer else name_line
    parts = [
        f"drawtext=fontfile=bold.ttf:textfile={text_file(work, out + '.title.txt', scene['title'])}:fontcolor=white:fontsize=104:x=(w-text_w)/2:y=h/2-150",
        f"drawtext=fontfile=regular.ttf:textfile={text_file(work, out + '.subtitle.txt', scene.get('subtitle', ''))}:fontcolor=0xcbd5e1:fontsize=46:x=(w-text_w)/2:y=h/2+10",
        f"drawtext=fontfile=regular.ttf:textfile={text_file(work, out + '.footer.txt', footer)}:fontcolor=0x94a3b8:fontsize=32:x=(w-text_w)/2:y=h/2+110",
        f'fade=t=in:st=0:d=0.4,fade=t=out:st={scene["seconds"] - 0.4}:d=0.4',
    ]
    run(['ffmpeg', '-y', '-f', 'lavfi', '-i', f'color=c={BACKGROUND}:s={WIDTH}x{HEIGHT}:r={FPS}:d={scene["seconds"]}',
         '-vf', ','.join(parts), '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-r', str(FPS), out], work)


def clip(scene: dict, work: Path, out: str) -> None:
    seconds = scene['seconds']
    filters = [
        f'scale={WIDTH}:{HEIGHT}:force_original_aspect_ratio=decrease',
        f'pad={WIDTH}:{HEIGHT}:(ow-iw)/2:(oh-ih)/2:color=white',
        f'fps={FPS}',
        f'tpad=stop_mode=clone:stop_duration={seconds}',
        f'trim=duration={seconds}',
        'setpts=PTS-STARTPTS',
    ]
    if scene.get('label'):
        label = text_file(work, out + '.label.txt', scene['label'])
        filters.append(f'drawtext=fontfile=bold.ttf:textfile={label}:fontcolor=white:fontsize=34:box=1:boxcolor=0x4f46e5@0.92:boxborderw=18:x=48:y=44')
    filters.append(f'fade=t=in:st=0:d=0.3,fade=t=out:st={seconds - 0.3}:d=0.3')
    run(['ffmpeg', '-y', '-i', str(find_clip(scene['id'])), '-an', '-vf', ','.join(filters),
         '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-r', str(FPS), out], work)


def timestamp(seconds: float) -> str:
    milliseconds = round(seconds * 1000)
    hours, rest = divmod(milliseconds, 3_600_000)
    minutes, rest = divmod(rest, 60_000)
    secs, millis = divmod(rest, 1000)
    return f'{hours:02}:{minutes:02}:{secs:02},{millis:03}'


def captions(scenes: list) -> str:
    blocks, offset, number = [], 0.0, 1
    for scene in scenes:
        for start, end, text in scene['captions']:
            blocks.append(f'{number}\n{timestamp(offset + start)} --> {timestamp(offset + end)}\n{text}\n')
            number += 1
        offset += scene['seconds']
    return '\n'.join(blocks)


def main() -> None:
    parser = argparse.ArgumentParser(description='Assemble the ExpenseHub LinkedIn video from real recordings.')
    parser.add_argument('--voiceover', type=Path, help='one audio file with the whole voice-over')
    parser.add_argument('--name', help='your name, for the closing card')
    options = parser.parse_args()

    for tool in ('ffmpeg', 'ffprobe'):
        if shutil.which(tool) is None:
            sys.exit(f'{tool} is not on PATH. Install ffmpeg first (winget install Gyan.FFmpeg).')
    for kind, font in FONTS.items():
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
        print(f'Scene {scene["id"]} ({scene["seconds"]} s)')
        card(scene, work, out, options.name) if scene['type'] == 'card' else clip(scene, work, out)
        parts.append(out)

    (work / 'parts.txt').write_text(''.join(f"file '{part}'\n" for part in parts), encoding='utf-8')
    run(['ffmpeg', '-y', '-f', 'concat', '-safe', '0', '-i', 'parts.txt', '-c', 'copy', 'joined.mp4'], work)

    srt = captions(scenes)
    (work / 'captions.srt').write_text(srt, encoding='utf-8')
    total = sum(scene['seconds'] for scene in scenes)
    style = 'FontName=Segoe UI,FontSize=22,PrimaryColour=&H00FFFFFF,OutlineColour=&H00000000,BackColour=&H99000000,BorderStyle=4,Outline=0,Shadow=0,MarginV=36'
    audio = (['-i', str(options.voiceover.resolve())] if options.voiceover
             else ['-f', 'lavfi', '-i', 'anullsrc=channel_layout=stereo:sample_rate=48000'])
    run(['ffmpeg', '-y', '-i', 'joined.mp4', *audio,
         '-vf', f"subtitles=captions.srt:force_style='{style}'",
         '-map', '0:v', '-map', '1:a', '-t', str(total),
         '-c:v', 'libx264', '-preset', 'slow', '-crf', '18', '-pix_fmt', 'yuv420p', '-movflags', '+faststart',
         '-c:a', 'aac', '-b:a', '160k', 'final.mp4'], work)

    output = HERE / 'output'
    shutil.copyfile(work / 'final.mp4', output / 'expensehub-linkedin-demo.mp4')
    (output / 'expensehub-linkedin-demo.srt').write_text(srt, encoding='utf-8')
    print(f'\nDone ({total} s): {output / "expensehub-linkedin-demo.mp4"}\nCaptions file: {output / "expensehub-linkedin-demo.srt"}')


if __name__ == '__main__':
    main()
