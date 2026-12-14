"""Check both Laravel chart settings against a temporary SQLite database."""
from io import BytesIO
from PIL import Image
import os
import subprocess
import tempfile
import time
from pathlib import Path
from playwright.sync_api import sync_playwright

root = Path("storage/screens/engines")
root.mkdir(parents=True, exist_ok=True)


def check(browser, engine):
    p = browser.new_page(has_touch=True,viewport={"width":1440, "height":1024})
    p.set_default_timeout(7000)
    errors = []
    p.on("pageerror", lambda e: errors.append(str(e)))
    def shot(name):
        p.wait_for_timeout(350)
        p.screenshot(path=root/f"{engine}-{name}.png", full_page=True)
    def click(text):
        p.get_by_text(text, exact=True).first.click()
    def title(text):
        p.get_by_title(text, exact=True).first.click()
    try:
        p.goto("http://127.0.0.1:8137")
        p.wait_for_selector(".auth")
        if engine=="tradingview":
            shot("intro")
            p.wait_for_timeout(4600)
            shot("end")
            p.wait_for_timeout(2600)
            shot("held")
            assert (root/f"{engine}-end.png").read_bytes()==(root/f"{engine}-held.png").read_bytes()
        assert not p.get_by_text("Регистрация", exact=True).count()
        p.get_by_placeholder("Email или номер телефона").fill("test@example.com")
        p.get_by_placeholder("Пароль").fill("password")
        click("Войти")
        p.wait_for_selector(".plot")
        assert p.locator(".tvhost").count()==int(engine=="tradingview")
        shot("pair")
        p.locator(".search input").fill("NAS100")
        click("NAS100")
        p.locator(".instrument").filter(has_text="NAS100").wait_for()
        assert p.locator(".instrument img").evaluate("i=>i.naturalWidth>0")
        title("Сменить тему")
        p.mouse.move(1100,40)
        shot("menu")
        p.mouse.move(26,184)
        shot("expanded")
        p.mouse.move(1100,40)
        for width in [1440,768,390,320]:
            p.set_viewport_size({"width":width,"height":920})
            click("Симулятор рынка")
            p.wait_for_selector(".playback")
            shot(f"controls-{width}")
            assert p.evaluate("document.documentElement.scrollWidth<=innerWidth")
            assert p.locator(".playback, .playback button").evaluate_all(
                "els=>els.length===3&&els.every(e=>e.scrollWidth<=e.clientWidth+1&&e.scrollHeight<=e.clientHeight+1)")
            p.keyboard.press("Escape")
        p.set_viewport_size({"width":1440,"height":1024})
        for study,mode in [("EMA","overlay"),("RSI","add"),("Percentage Price Oscillator","add")]:
            title("Индикаторы")
            p.locator(".browser select").select_option(value=mode)
            p.locator(".browser .item").filter(has_text=study).first.click()
            p.locator(".ind").filter(has_text=study).first.wait_for()
        shot("studies")
        if engine=="tradingview":
            assert p.locator(".tvhost canvas").count()>=8
        while p.locator(".dropStudy").count():
            p.locator(".dropStudy").first.click()
        for kind in ["Монохромные свечи","Бары","Линия","Свечи"]:
            title("Тип графика")
            click(kind)
            if engine=="tradingview":
                p.wait_for_selector(f'.tvhost[data-kind="{kind}"]')
        title("Линия")
        box=p.locator(".plot").bounding_box()
        p.mouse.move(box["x"]+340,box["y"]+315)
        p.mouse.down()
        p.mouse.move(box["x"]+590,box["y"]+435,steps=6)
        p.mouse.up()
        def shapes():
            return p.evaluate("Object.keys(localStorage).filter(k=>k.startsWith('draw:')).flatMap(k=>JSON.parse(localStorage[k]))")
        def stroke():
            p.wait_for_timeout(240)
            im=Image.open(BytesIO(p.locator(".plot").screenshot())).convert("RGB")
            pixels=im.load()
            return [(x,y) for y in range(90,im.height-90) for x in range(5,im.width-80)
                if pixels[x,y]==(129,100,250)]
        before=stroke()
        assert any(abs(x-465)<4 and abs(y-375)<4 for x,y in before),before[:10]
        title("Приблизить")
        after=stroke()
        assert after and min(x for x,y in after)<min(x for x,y in before)-10
        title("Курсор")
        shot("drawing")
        title("Отдалить")
        p.wait_for_timeout(400)
        def tap(x,y):
            p.mouse.click(box["x"]+x,box["y"]+y)
        def tool(label):
            p.locator(".tools").get_by_title(label,exact=True).click()
        tool("Уровни Фибоначчи")
        tap(480,120)
        tap(720,350)
        tool("Ломаная")
        tap(140,310)
        tap(315,370)
        tap(420,285)
        click("Завершить линию")
        tool("Диапазон")
        tap(770,180)
        tap(940,380)
        tool("Текст")
        tap(200,410)
        p.get_by_placeholder("Текст на графике").fill("Тест")
        p.keyboard.press("Enter")
        tool("Кисть")
        p.mouse.move(box["x"]+430,box["y"]+470)
        p.mouse.down()
        p.mouse.move(box["x"]+580,box["y"]+415,steps=12)
        p.mouse.move(box["x"]+700,box["y"]+471,steps=12)
        p.mouse.up()
        tool("Смайлик")
        tap(350,430)
        assert [s["tool"] for s in shapes()]==[1,2,3,4,5,6,7],shapes()
        assert len(shapes()[2]["points"])==3
        assert shapes()[4]["text"]=="Тест"
        assert len(shapes()[5]["points"])>12
        tool("Курсор")
        shot("tools")
        assert len(stroke())>1700
        tool("Видимость")
        assert len(stroke())<10
        tool("Видимость")
        assert len(stroke())>1700
        tool("Удалить всё")
        assert not shapes() and len(stroke())<10
        title("Отменить")
        assert len(shapes())==7 and len(stroke())>1700
        title("Повторить")
        assert not shapes()
        tool("Магнит")
        tool("Линия")
        tap(215,166)
        tap(635,311)
        assert all(t%60==0 for t,v in shapes()[0]["points"])
        tool("Магнит")
        tool("Курсор")
        p.reload()
        p.wait_for_selector(".plot")
        # Local mode starts on EUR/USD. Drawings belong to a specific instrument.
        if "NAS100" not in p.locator(".instrument").inner_text():
            assert len(stroke())<10
            p.locator(".search input").fill("NAS100")
            click("NAS100")
            p.locator(".instrument").filter(has_text="NAS100").wait_for()
        assert len(stroke())>120
        tool("Удалить всё")
        p.set_viewport_size({"width":390,"height":844})
        p.wait_for_timeout(450)
        assert p.locator(".tools").evaluate("el=>el.scrollWidth<=el.clientWidth+1")
        tool("Линия")
        box=p.locator(".plot").bounding_box()
        for x,y in [(60,120),(186,234)]:
            p.touchscreen.tap(box["x"]+x,box["y"]+y)
        assert len(shapes())==1
        assert len(stroke())>65
        shot("touch")
        p.set_viewport_size({"width":1440,"height":1024})
        title("Журнал")
        shot("journal")
        assert p.evaluate("Array.from(document.images).every(i=>i.naturalWidth>0)")
        assert not errors,errors
        print("PASS",engine,flush=True)
    except Exception:
        print(errors,flush=True)
        shot("failure")
        raise
    finally:
        p.close()


with tempfile.TemporaryDirectory() as tmp, sync_playwright() as pw:
    db=Path(tmp)/"db.sqlite"
    db.touch()
    env=dict(os.environ,FAST_START="true",DB_CONNECTION="sqlite",DB_DATABASE=str(db),SESSION_COOKIE="chart_test")
    subprocess.run(["php","artisan","migrate","--seed","--force","--quiet","--no-interaction"],env=env,check=True)
    browser=pw.chromium.launch()
    for engine in ["tradingview","legacy"]:
        env["CHART_ENGINE"]=engine
        server=subprocess.Popen(["php","-S","127.0.0.1:8137","../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"],cwd="public",env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        try:
            time.sleep(.8)
            assert server.poll() is None
            check(browser,engine)
        finally:
            server.terminate()
            server.wait()
    browser.close()
