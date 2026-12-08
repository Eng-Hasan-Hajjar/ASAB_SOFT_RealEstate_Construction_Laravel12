# V11 Phase 1 browser verification. Usage: seed a scratch DB with an accountant acc@example.test, run 'php artisan serve --port=8765', then: python3 verification/v11_phase1_e2e.py
import sys
from playwright.sync_api import sync_playwright
B='http://127.0.0.1:8765'
out=[]
def ok(name,cond): out.append(('PASS' if cond else 'FAIL')+' '+name)
with sync_playwright() as p:
    br=p.chromium.launch()
    for vp,label in [({'width':1366,'height':900},'desktop'),({'width':390,'height':844},'mobile')]:
        ctx=br.new_context(viewport=vp,locale='ar')
        pg=ctx.new_page(); errors=[]
        pg.on('pageerror',lambda e: errors.append(str(e)))
        pg.on('console',lambda m: errors.append(m.text) if m.type=='error' and 'ERR_TUNNEL' not in m.text else None)
        pg.goto(B+'/login'); pg.fill('input[name=email]','acc@example.test'); pg.fill('input[name=password]','OnlyForTests.99')
        pg.click('button[type=submit]'); pg.wait_for_load_state('networkidle')
        pg.goto(B+'/quick-receipt'); pg.wait_for_load_state('networkidle')
        ok(label+': searchable toggle rendered', pg.locator('.ss-toggle').count()>=1)
        pg.locator('.v11-qr-search .ss-toggle').click()
        pg.keyboard.type('احمد')  # no hamza, must match أحمد
        print('waiting', label, flush=True); pg.wait_for_selector('.v11-qr-search .ss-option', timeout=15000)
        ok(label+': remote search hamza-insensitive', 'أحمد العتيبي' in pg.locator('.v11-qr-search .ss-list').inner_text())
        with pg.expect_navigation(): pg.keyboard.press('Enter')
        pg.wait_for_load_state('networkidle')
        ok(label+': keyboard select autosubmits to tenant', 'contact=' in pg.url and pg.locator('text=INV-E2E-3').count()>0)
        if label=='desktop':
            pg.screenshot(path='docs/v11-phase1/quick-receipt-desktop.png',full_page=True)
            pg.evaluate("document.querySelector('#qrAmount').removeAttribute('max')")
            pg.fill('#qrAmount','99999')
            with pg.expect_navigation(): pg.click('.v11-qr-submit button')
            ok('desktop: over-amount refused with message', 'يتجاوز المستحق' in pg.content() or 'أعلى من الرصيد' in pg.content())
            pg.fill('#qrAmount','50')
            with pg.expect_navigation(): pg.click('.v11-qr-submit button')
            ok('desktop: receipt saved and printable', '/quick-receipt/' in pg.url and 'سند قبض' in pg.content())
            pg.screenshot(path='docs/v11-phase1/receipt-print.png',full_page=True)
            pg.go_back(); pg.wait_for_load_state('networkidle')
        else:
            pg.screenshot(path='docs/v11-phase1/quick-receipt-mobile.png',full_page=True)
            sw=pg.evaluate('document.documentElement.scrollWidth<=document.documentElement.clientWidth+1')
            ok('mobile: no horizontal overflow', sw)
            ok('mobile: closed dropdown panel is hidden', pg.evaluate("[...document.querySelectorAll('.ss-panel')].every(p=>getComputedStyle(p).display==='none')"))
        # Local searchable dropdown on lease create? accountant cannot; use finance form property select (local, >=1 option forced via data-searchable)
        pg.goto(B+'/finance'); pg.wait_for_load_state('networkidle')
        t=pg.locator('select[name=property_id]').locator('xpath=..').locator('.ss-toggle')
        ok(label+': finance property list enhanced', t.count()==1)
        pg.evaluate("document.documentElement.dataset.theme='dark'")
        bg=pg.evaluate("getComputedStyle(document.querySelector('.ss-toggle')).backgroundColor")
        ok(label+': dark theme applied to dropdown ('+bg+')', bg not in ('rgb(255, 255, 255)',))
        ok(label+': no JS errors '+str(errors[:2]), not errors)
        ctx.close()
    br.close()
print('\n'.join(out))
sys.exit(0 if all(l.startswith('PASS') for l in out) else 1)
