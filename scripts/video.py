"""Assemble actual recorded browser interactions and two evidence frames."""
from pathlib import Path
import subprocess

root = Path('.demo/film')
scenes = [
    ('../upload.png', 6, '01   Установка ZIP', 'Стандартная админка WordPress. Плагин не требует внешнего сервера.'),
    ('import.webm', 19, '02   Новый прайс', 'Предпросмотр и обновление 20 позиций в фоне. Остальной каталог не меняется.'),
    ('store.webm', 21, '03   Кабинет Office', '10 400 ₽ за штуку, от трёх единиц. Запрос КП сохраняется в WooCommerce без оплаты.'),
    ('audit.webm', 15, '04   Диагностика', 'Проблемное изображение: 2048 px. Сначала проверка, потом обратимое правило.'),
    ('proof.png', 10, '05   Проверка переноса', 'Два стенда MariaDB. Результаты локального прогона, а не данные работающего бизнеса.')
]
def duration(file):
    return float(subprocess.check_output(['ffprobe','-v','error','-show_entries','format=duration','-of','csv=p=0',str(file)]))
font=Path('/usr/share/fonts/truetype/dejavu')
concat=[]
for i,(file,seconds,title,label) in enumerate(scenes):
    src=root/file
    dest=root/f'{i}.mp4'
    titlefile=root/f'title{i}.txt'
    titlefile.write_text(title)
    caption=root/f'label{i}.txt'
    caption.write_text(label)
    args=['ffmpeg','-loglevel','error','-y']
    if src.suffix=='.png':
        args += ['-loop','1','-framerate','15','-i',str(src)]
        lead=''
    else:
        args += ['-i',str(src)]
        lead=f'trim=start=0.55,setpts=(PTS-STARTPTS)*{seconds/(duration(src)-.55):.8f},tpad=stop_mode=clone:stop_duration=2,'
    vf=(lead+'fps=15,scale=1152:800,pad=1152:894:0:0:color=0x132f64,'
        f'drawtext=fontfile={font}/DejaVuSans-Bold.ttf:textfile={titlefile}:x=32:y=817:fontsize=24:fontcolor=0xffc581,'
        f'drawtext=fontfile={font}/DejaVuSans.ttf:textfile={caption}:x=32:y=856:fontsize=17:fontcolor=white,'
        f'fade=t=in:st=0:d=0.18,fade=t=out:st={seconds-.22}:d=0.20')
    args += ['-vf',vf,'-t',str(seconds),'-an','-c:v','libx264','-pix_fmt','yuv420p','-threads','2','-crf','24','-preset','fast',str(dest)]
    subprocess.run(args,check=True)
    concat.append(f"file '{i}.mp4'\n")
(root/'list.txt').write_text(''.join(concat))
target=Path('docs/demo.mp4')
subprocess.run(['ffmpeg','-loglevel','error','-y','-f','concat','-safe','1','-i',str(root/'list.txt'),'-c','copy','-movflags','+faststart',str(target)],check=True)
assert 70 < duration(target) < 72
print(f'{target}: {duration(target):.2f} s, {target.stat().st_size} bytes')

# Chromium builds without proprietary codecs can still play the local portfolio page.
webm = target.with_suffix('.webm')
subprocess.run([
    'ffmpeg', '-loglevel', 'error', '-y', '-i', str(target), '-an',
    '-vf', 'fps=12', '-c:v', 'libvpx-vp9', '-threads', '2',
    '-row-mt', '1', '-deadline', 'good', '-cpu-used', '5',
    '-pix_fmt', 'yuv420p', '-crf', '33', '-b:v', '0', str(webm)
], check=True)
assert 70 < duration(webm) < 72
print(f'{webm}: {duration(webm):.2f} s, {webm.stat().st_size} bytes')
