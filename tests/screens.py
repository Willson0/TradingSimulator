import os,time,json
from pathlib import Path
from playwright.sync_api import sync_playwright
from PIL import Image,ImageDraw
from io import BytesIO

root=Path('storage/screens/matrix')
root.mkdir(parents=True,exist_ok=True)
base=os.getenv('SIMULATOR_URL','http://127.0.0.1:8127')
captured=set()
errors=[]
widths=[int(w) for w in os.getenv('WIDTHS','1440,390,768,320').split(',')]
def click(s):p.get_by_text(s,exact=True).first.click()
def title(s):p.get_by_title(s,exact=True).first.click()
def escape():p.keyboard.press('Escape')
def theme(dark):
    if bool(p.locator('.desk.dark').count())!=dark:title('Сменить тему')
def shot(*ids):
    for w in widths:
        h=(1024 if ids[0]>=44 else 1249 if ids[0]==38 else 1109) if w==1440 else {390:844,768:1024,320:680}.get(w,900)
        p.set_viewport_size(dict(width=w,height=h))
        p.wait_for_timeout(180)
        p.evaluate('document.fonts.ready')
        extra=p.evaluate('document.documentElement.scrollWidth-innerWidth')
        if extra>1:errors.append((ids,w,'overflow',extra))
        if p.evaluate('Array.from(document.images).some(i=>i.complete&&!i.naturalWidth)'):errors.append((ids,w,'missing image'))
        data=p.screenshot(full_page=True)
        for i in ids:
            (root/f'{i}-{w}.png').write_bytes(data)
            captured.add(i)
    p.set_viewport_size(dict(width=1440,height=1109))
def home():p.mouse.move(1100,40);p.wait_for_timeout(260)
def journal():
    title('Журнал')
    home()
    p.wait_for_selector('.journal')
def graph():
    title('График')
    home()
def study(name,mode='panel'):
    title('Индикаторы')
    p.locator('.browser select').select_option(value=mode)
    p.locator('.browser .item').filter(has_text=name).first.click()
    p.wait_for_selector('.ind')
def buy():
    click('Купить')
    click('Открыть сделку')
    p.wait_for_selector('.ticket',state='hidden')
    p.wait_for_selector('.ledger')
def fail_response(route):route.fulfill(status=503,json={'message':'Ошибка загрузки'})
def empty_response(route):
    data=route.fetch().json()
    data['bars']=[]
    route.fulfill(json=data)
def collect(width):
    cw,ch=(330,274) if width>800 else (170,355)
    for start in range(0,47,16):
        canvas=Image.new('RGB',(cw*4,ch*4),'#dad9e1')
        for i in range(start,min(47,start+16)):
            path=root/f'{i}-{width}.png'
            if not path.exists():continue
            im=Image.open(path);im.thumbnail((cw-3,ch-18))
            x=(i%4)*cw;y=((i-start)//4)*ch
            canvas.paste(im,(x,y+16))
            ImageDraw.Draw(canvas).text((x,y),str(i),fill='black')
        canvas.save(root/f'overview-{width}-{start}.png')

with sync_playwright() as pw:
    b=pw.chromium.launch()
    p=b.new_page(viewport=dict(width=1440,height=1024))
    p.set_default_timeout(7000)
    p.on('pageerror',lambda e: errors.append(str(e)))
    try:
        p.goto(base)
        p.wait_for_selector('.auth')
        shot(44)
        p.get_by_placeholder('Email или номер телефона').fill('trader@example.test')
        p.get_by_placeholder('Пароль').fill('bad-password')
        p.wait_for_timeout(3400)
        p.get_by_placeholder('Пароль').blur()
        shot(45)
        click('Войти')
        p.wait_for_selector('.authError')
        shot(46)
        p.get_by_placeholder('Email или номер телефона').fill(os.getenv('SIMULATOR_LOGIN','test@example.com'))
        p.get_by_placeholder('Пароль').fill(os.getenv('SIMULATOR_PASSWORD','password'))
        click('Войти')
        p.wait_for_selector('.plot')
        home()
        shot(39)
        theme(True);shot(42)
        theme(False)
        buy();shot(31)
        p.wait_for_timeout(3400)
        home()
        shot(27,37)
        p.mouse.move(22,120);p.wait_for_timeout(300)
        shot(0,40)
        home()
        click('Торговать');shot(4);escape()
        theme(True);home();shot(9,17)
        p.mouse.move(22,120);p.wait_for_timeout(280);shot(8)
        home();buy();shot(19)
        p.wait_for_timeout(3400)
        for dark,mono,single,double,overlay,offline in [(True,15,10,13,14,24),(False,7,6,5,2,25)]:
            theme(dark);home()
            title('Тип графика');click('Монохромные свечи');shot(mono)
            title('Тип графика');click('Свечи')
            study('ADR');shot(single,*([36] if not dark else []))
            study('RSI','add');shot(double,*([35] if not dark else []))
            while p.locator('.dropStudy').count():p.locator('.dropStudy').first.click()
            for item in ['SMA','EMA','Chandelier Exit','Auto Key Levels']:study(item,'overlay')
            shot(overlay)
            while p.locator('.dropStudy').count():p.locator('.dropStudy').first.click()
            p.context.set_offline(True)
            p.wait_for_selector('.offline')
            shot(offline)
            p.context.set_offline(False)
            p.wait_for_timeout(800)
        buy();p.wait_for_timeout(3600);shot(38)
        for _ in range(2):
            title('Закрыть сделку')
            p.wait_for_timeout(850)
        p.wait_for_timeout(2800)
        journal();shot(1,34)
        p.mouse.move(22,120);p.wait_for_timeout(260);shot(41)
        home();click('Подробнее');shot(3);escape()
        theme(True);home();shot(11,43)
        click('Подробнее');shot(12);escape();graph()
        title('Индикаторы');click('Мои скрипты');click('Volatility Signals.py')
        p.locator('textarea').fill('def calculate_signal(data):\n    return unknown_value')
        click('Запустить')
        p.wait_for_selector('.pythonFailure',timeout=20000)
        shot(21);escape()
        theme(False)
        title('Индикаторы');click('Мои скрипты');click('Volatility Signals.py');click('Запустить')
        p.wait_for_selector('.pythonFailure',timeout=20000)
        shot(28);escape()
        for dark,empty,fail,load,skeleton in [(False,29,26,33,32),(True,23,20,18,16)]:
            theme(dark);home()
            p.route('**/api/market?*',empty_response)
            click('5m');p.wait_for_selector('.no-data');shot(empty)
            p.unroute('**/api/market?*');click('1m');p.wait_for_selector('.plot')
            p.route('**/api/market?*',fail_response)
            click('5m')
            p.wait_for_selector('.loadError');shot(fail)
            click('Повторить');p.get_by_role('heading',name='Ошибка загрузки').wait_for();shot(load)
            p.reload();p.wait_for_selector('.loadError')
            p.unroute('**/api/market?*')
            delayed=[]
            p.route('**/api/market?*',lambda route:delayed.append(route))
            p.reload();p.wait_for_selector('.skeleton');shot(skeleton)
            p.unroute('**/api/market?*')
            p.reload()
            p.wait_for_selector('.plot')
        click('Симулятор рынка');click('Завершить симуляцию');click('Завершить')
        p.wait_for_selector('.report');shot(22)
        escape();theme(False);click('Симулятор рынка');shot(30)
        print('Captured',len(captured),'states across',widths,'missing',set(range(47))-captured,flush=True)
        assert captured==set(range(47))
        assert not errors,errors
    except Exception:
        print('errors',errors,'completed',sorted(captured),flush=True)
        p.screenshot(path=root/'failure.png',full_page=True)
        raise
    finally:
        b.close()
        for w in widths:collect(w)
