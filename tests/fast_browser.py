"""Exercise Laravel and Vue against a disposable loopback HTTP fixture."""
import json, os, subprocess, threading, time, urllib.request, tempfile
from pathlib import Path
from urllib.parse import urlparse, parse_qs
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer
from playwright.sync_api import sync_playwright
from datetime import datetime,timezone

out=Path('storage/screens')
out.mkdir(exist_ok=True)
events=[]
def stamp(t):
    return datetime.fromtimestamp(t,timezone.utc).isoformat()
class Service(BaseHTTPRequestHandler):
    refresh=0
    sim=None
    positions=[]
    items=[]
    def log_message(self,*args):pass
    def reply(self,obj,status=200):
        self.send_response(status)
        self.send_header('Content-Type','application/json')
        self.end_headers()
        if status!=204:self.wfile.write(json.dumps(obj).encode())
    def dispatch(self):
        cls=Service
        url=urlparse(self.path)
        path=url.path
        d=json.loads(self.rfile.read(int(self.headers.get('Content-Length','0'))) or '{}')
        events.append((self.command,path))
        if path=='/auth/login':
            assert set(d)=={'email','password'}
            if d['password']=='wrong':return self.reply({},401)
            if d['password']=='expired':return self.reply({},403)
            return self.reply(dict(access_token='access0',refresh_token='refresh0',token_type='bearer'))
        if path=='/auth/refresh':
            assert d=={'refresh_token':'refresh'+str(cls.refresh)}
            cls.refresh+=1
            return self.reply(dict(access_token='access'+str(cls.refresh),refresh_token='refresh'+str(cls.refresh)))
        assert self.headers.get('Authorization')=='Bearer access'+str(cls.refresh)
        if path=='/auth/me':
            if cls.refresh<1:return self.reply({},401)
            return self.reply(dict(id='test-1',email='fixture@example.test',username='Трейдер',status='active'))
        item=dict(id='eurusd',symbol='EURUSD',provider='oanda',precision=5,status='active')
        if path=='/instruments':
            if cls.refresh<2:return self.reply({},401)
            return self.reply(dict(items=[item],total=1))
        if path=='/instruments/eurusd':return self.reply(dict(**item,supported_timeframes=['1m','5m','1h','1d']))
        if path=='/market/EURUSD/last':return self.reply(dict(price=1.123,timestamp=stamp(time.time())))
        if path=='/market/EURUSD/clusters':
            t=datetime.fromisoformat(parse_qs(url.query)['to'][0].replace('Z','+00:00')).timestamp()
            return self.reply(dict(clusters=[dict(timestamp=stamp(t-60*i),price=1.123,buy_volume=800,sell_volume=700,delta=100) for i in range(10)]))
        if path=='/market/EURUSD/candles':
            q=parse_qs(url.query)
            assert q['provider']==['oanda']
            t=datetime.fromisoformat(q['to'][0].replace('Z','+00:00')).timestamp()
            candles=[dict(timestamp=stamp(t-60*i),open=1.12,close=1.123,high=1.13,low=1.11,volume=100+i) for i in reversed(range(10))]
            return self.reply(dict(candles=candles))
        if path=='/simulations':
            assert d['instrument_id']=='eurusd' and d['timeframe']=='1m'
            cls.sim=dict(id='s1',**d,current_timestamp=d['start_at'],status='paused',speed=1)
            return self.reply(cls.sim)
        if path=='/simulations/s1':return self.reply(cls.sim)
        if path=='/simulations/s1/positions':return self.reply(dict(positions=cls.positions,total=len(cls.positions)))
        if path=='/positions':
            assert d==dict(simulation_id='s1',size=1000,side='long')
            cls.positions.append(dict(**d,id='p1',entry_price=1.123,current_price=1.123,pnl=0,status='open'))
            return self.reply(cls.positions[0])
        if path=='/positions/p1/close':
            cls.positions[0].update(status='closed',exit_price=1.125,realized_pnl=2,closed_at=cls.sim['current_timestamp'])
            return self.reply(cls.positions[0])
        if path.startswith('/simulations/s1/'):
            action=path.split('/')[-1]
            cls.sim['status']={'play':'running','pause':'paused','stop':'stopped','next':'paused'}[action]
            if action=='next':
                assert d=={'steps':1}
                cls.sim['current_timestamp']=stamp(datetime.fromisoformat(cls.sim['start_at'].replace('Z','+00:00')).timestamp()+60)
                cls.positions[0].update(pnl=2,current_price=1.125)
            if action=='play':assert d=={'speed':1}
            return self.reply(cls.sim)
        if path=='/indicators':
            if self.command=='POST':
                cls.items.append(dict(**d,id='i1',version=1))
                return self.reply(cls.items[0])
            return self.reply(dict(items=cls.items,total=len(cls.items)))
        if path=='/indicators/i1':
            if self.command=='DELETE':
                cls.items=[]
                return self.reply({},204)
            if self.command=='PUT':cls.items[0].update(**d,version=2)
            return self.reply(cls.items[0])
        if path=='/indicators/i1/versions':return self.reply(dict(versions=[dict(version=1)]))
        if path=='/internal/run':
            assert d['instrument']=='EURUSD' and d['version']==2
            return self.reply(dict(job_id='j1',status='queued'))
        if path=='/internal/jobs/j1':return self.reply(dict(status='completed',result=[dict(timestamp=cls.sim['current_timestamp'],value=42)]))
        self.reply({},404)
    do_GET=do_POST=do_PUT=do_DELETE=dispatch

def run(base):
    with sync_playwright() as pw:
        browser=pw.chromium.launch()
        p=browser.new_page(viewport={'width':1440,'height':1024})
        p.set_default_timeout(6000)
        errors=[]
        p.on('pageerror',lambda e:errors.append(str(e)))
        p.on('response',lambda r:print('HTTP',r.status,r.url,r.text()[:250]) if r.status>=400 else None)
        def click(s):p.get_by_text(s,exact=True).first.click()
        def title(s):p.get_by_title(s,exact=True).first.click()
        def shot(name):p.screenshot(path=out/('fast-'+name+'.png'),full_page=True)
        try:
            p.goto(base)
            p.wait_for_selector('.auth')
            assert p.locator('meta[name=fast]').count()
            assert not p.get_by_text('Регистрация',exact=True).count()
            assert p.request.post(base+'/api/register',headers={'X-CSRF-TOKEN':p.locator('meta[name=csrf-token]').get_attribute('content'),'Accept':'application/json'}).status==404
            p.locator('.auth input').first.fill('fixture@example.test')
            p.route('**/api/login',lambda route:route.fulfill(status=200,content_type='text/html',body='<html></html>'),times=1)
            p.get_by_placeholder('Пароль').fill('invalid-response')
            click('Войти')
            p.get_by_text('Некорректный ответ сервера',exact=True).wait_for()
            for password,msg in [('wrong','Неверный пароль'),('expired','Нет активной подписки'),('valid',None)]:
                p.get_by_placeholder('Пароль').fill(password)
                if password=='valid':shot('filled')
                click('Войти')
                if msg:
                    p.get_by_text(msg,exact=True).wait_for()
                    shot(password)
            p.wait_for_selector('.plot')
            assert Service.refresh==2
            assert p.locator('.instrument').inner_text().startswith('EURUSD')
            p.set_viewport_size({'width':1440,'height':1109})
            shot('preview')
            title('Индикаторы')
            with p.expect_response(lambda response:'profile=1' in response.url) as received:
                p.locator('.browser .item').filter(has_text='Auto Key Levels').first.click()
            assert received.value.json()['bars'][-1]['levels']==[[1.123,1500]]
            p.locator('.dropStudy').first.click()
            assert not p.get_by_text('Кластеры объёма').count()
            depth=p.request.get(base+'/api/depth?symbol=EURUSD&interval=60')
            assert depth.ok and depth.json()['clusters'][0]['delta']==100
            click('Симулятор рынка')
            click('Новая симуляция')
            p.wait_for_selector('.simulator',state='hidden')
            click('Купить')
            p.locator('.ticket input').first.fill('1000')
            click('Открыть сделку')
            p.wait_for_selector('.ledger')
            click('Симулятор рынка')
            click('Шаг 1m')
            p.wait_for_function("document.querySelector('.pnl b')?.textContent.includes('+2')")
            click('Старт')
            p.locator('.playing button').click()
            p.wait_for_selector('.playing',state='hidden')
            p.reload()
            p.wait_for_selector('.ledger')
            shot('position')
            title('Индикаторы')
            click('Мои скрипты')
            p.on('dialog',lambda dialog:dialog.accept('Volume test'))
            click('＋ Новый индикатор')
            click('Сохранить')
            p.locator('.indicators .item').filter(has_text='Volume test').click()
            click('Запустить')
            p.wait_for_selector('.ind')
            p.mouse.move(1100, 40)
            p.locator('.ind').filter(has_text='42').wait_for()
            assert '42' in p.locator('.ind').inner_text()
            title('Индикаторы')
            click('Мои скрипты')
            p.locator('.indicators .item').filter(has_text='Volume test').click()
            click('Удалить')
            click('Подтвердить удаление')
            p.wait_for_selector('textarea',state='hidden')
            assert not Service.items
            p.keyboard.press('Escape')
            title('Закрыть сделку')
            p.wait_for_selector('.pnl',state='hidden')
            click('Симулятор рынка')
            click('Завершить симуляцию')
            click('Завершить')
            p.wait_for_selector('.report')
            assert '+2 $' in p.locator('.report').inner_text()
            shot('report')
            p.keyboard.press('Escape')
            title('Профиль')
            assert not p.get_by_text('Изменить профиль').count()
            shot('profile')
            click('Выйти')
            p.wait_for_selector('.auth')
            assert not errors,errors
            print('PASS',len(events),'requests',len(set(events)),'endpoint/method combinations')
        except Exception:
            shot('failure')
            print(errors,p.locator('body').inner_text()[:1000],events[-7:])
            raise
        finally:browser.close()

if __name__=='__main__':
    mock=ThreadingHTTPServer(('127.0.0.1',0),Service)
    threading.Thread(target=mock.serve_forever,daemon=True).start()
    with tempfile.TemporaryDirectory() as tmp:
        db=Path(tmp)/'test.sqlite'
        db.touch()
        env=dict(os.environ,FAST_URL='http://127.0.0.1:'+str(mock.server_port),FAST_RUNNER_ENABLED='true',DB_DATABASE=str(db),SESSION_COOKIE='test_fast_session',APP_DEBUG='false')
        env.pop('FAST_START',None)
        subprocess.run(['php','artisan','migrate','--force','--quiet','--no-interaction'],env=env,check=True)
        base='http://127.0.0.1:8138'
        server=subprocess.Popen(['php','-S','127.0.0.1:8138','../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'],cwd='public',env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        try:
            time.sleep(.8)
            assert server.poll() is None
            run(base)
        finally:
            server.terminate()
            server.wait()
            mock.shutdown()
