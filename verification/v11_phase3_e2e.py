# V11 Phase 3 browser verification: error pages, support-access flow, MFA page, owner console.
# Usage: scratch SQLite DB seeded with company "demo" (admin@example.test), owner@example.test (super_admin),
# one tenant, plan "pro" and a subscription ending in 10 days; APP_DEBUG=false php artisan serve --port=8768; then run.
import sys
from playwright.sync_api import sync_playwright
B = 'http://127.0.0.1:8768'; OUT = sys.argv[1] if len(sys.argv) > 1 else '.'
res = []
def ok(n, c): res.append(('PASS ' if c else 'FAIL ') + n)
def login(pg, email):
    pg.goto(B + '/login'); pg.fill('input[name=email]', email); pg.fill('input[name=password]', 'OnlyForTests.99')
    with pg.expect_navigation(): pg.click('button[type=submit]')
with sync_playwright() as p:
    br = p.chromium.launch()
    # --- error pages: light/dark × desktop/mobile
    for scheme in ['light', 'dark']:
        for vp, lab in [({'width': 1366, 'height': 800}, 'desktop'), ({'width': 390, 'height': 844}, 'mobile')]:
            ctx = br.new_context(viewport=vp, color_scheme=scheme); pg = ctx.new_page(); errs = []
            pg.on('console', lambda m: errs.append(m.text) if m.type == 'error' and 'ERR_TUNNEL' not in m.text and 'status of 404' not in m.text else None)
            r = pg.goto(B + '/this-page-does-not-exist')
            bg = pg.evaluate("getComputedStyle(document.body).backgroundColor")
            ovf = pg.evaluate('document.documentElement.scrollWidth<=document.documentElement.clientWidth+1')
            ok(f'404 {scheme} {lab}: status 404, Arabic title, no overflow, themed bg {bg}', r.status == 404 and 'الصفحة غير موجودة' in pg.content() and ovf and (bg != 'rgb(255, 255, 255)'))
            if lab == 'mobile' or scheme == 'dark': pg.screenshot(path=f'{OUT}/error-404-{scheme}-{lab}.png', full_page=True)
            ok(f'404 {scheme} {lab}: no JS errors {errs[:1]}', not errs)
            ctx.close()
    ctx = br.new_context(viewport={'width': 1366, 'height': 800}); pg = ctx.new_page()
    r = pg.goto(B + '/logout'); ok('405 on GET /logout', r.status == 405 and 'طريقة الطلب غير مسموحة' in pg.content())
    r = pg.goto(B + '/c/no-such/maintenance'); ok('404 on unknown portal company', r.status == 404)
    r = pg.goto(B + '/this-page-does-not-exist?lang=en'); ok('English-first only with ?lang=en', pg.evaluate('document.documentElement.dir') == 'ltr' and 'Page not found' in pg.content())
    for c in [502, 503, 504]:
        pg.goto(B + f'/errors/{c}.html')
        ok(f'static nginx {c}.html renders standalone', f'>{c}<' in pg.content() and 'عصب سوفت' in pg.content())
    pg.goto(B + '/errors/503.html'); pg.screenshot(path=f'{OUT}/static-503.png')
    ctx.close()
    # --- support access flow
    owner = br.new_context(viewport={'width': 1366, 'height': 900}); po = owner.new_page(); po.on('dialog', lambda d: d.accept())
    login(po, 'owner@example.test')
    ok('owner console lists company with subscription state, no tenant data', 'شركة عصب التجريبية' in po.content() and 'قارب على الانتهاء' in po.content() and 'مستأجر سري' not in po.content())
    r = po.request.post(B + '/platform/companies/1/enter', headers={'X-CSRF-TOKEN': po.evaluate("document.querySelector('meta[name=csrf-token]').content")})
    ok('direct POST enter without consent → 403', r.status == 403)
    po.click('details.v11-company summary')
    po.fill('input[name=reason]', 'مراجعة فواتير ديسمبر بطلب العميل'); po.select_option('select[name=scope]', 'full')
    with po.expect_navigation(): po.click('form[action$="/support-requests"] button')
    ok('support request sent', 'أُرسل طلب الدعم' in po.content())
    po.screenshot(path=f'{OUT}/owner-console.png', full_page=True)
    cust = br.new_context(viewport={'width': 1366, 'height': 900}); pc = cust.new_page(); pc.on('dialog', lambda d: d.accept())
    login(pc, 'admin@example.test')
    ok('customer admin sees pending-request banner and expiry banner', 'بانتظار قراركم' in pc.content() and 'ينتهي اشتراك الشركة خلال' in pc.content())
    pc.goto(B + '/settings/support-access'); pc.select_option('select[name=scope]', 'read_only')
    with pc.expect_navigation(): pc.click('form[action$="/approve"] button')
    ok('customer approved with narrowed scope (read only)', 'تمت الموافقة' in pc.content())
    po.goto(B + '/platform'); po.click('details.v11-company summary')
    with po.expect_navigation(): po.click('form[action$="/enter"] button')
    ok('owner enters with banner showing read-only scope', 'جلسة دعم فني لدى' in po.content() and 'قراءة فقط' in po.content())
    po.goto(B + '/manage/contacts'); ok('owner can read contacts in session', 'مستأجر سري' in po.content())
    po.screenshot(path=f'{OUT}/support-session-banner.png')
    tok = po.evaluate("document.querySelector('meta[name=csrf-token]').content")
    r = po.request.post(B + '/manage/contacts', form={'_token': tok, 'name': 'محاولة', 'type': 'tenant'})
    ok('write in read-only session → 403 branded page', r.status == 403)
    pc.goto(B + '/settings/support-access'); pc.locator('details.v11-more summary').first.click()
    ok('customer sees session log with GET modules.index', 'GET modules.index' in pc.content())
    pc.click('form[action$="/revoke"] button')
    with pc.expect_navigation(): pc.click('.asab-modal .btn.primary')   # app's own confirm dialog (V10)
    po.goto(B + '/dashboard')
    ok('after revoke, owner is bounced to platform', po.url.rstrip('/').endswith('/platform') and 'سحب العميل موافقته' in po.content())
    pc.screenshot(path=f'{OUT}/customer-support-log.png', full_page=True)
    # --- MFA page
    pc.goto(B + '/profile/mfa'); ok('MFA setup page shows secret and otpauth URI', 'otpauth://totp/' in pc.content())
    pc.screenshot(path=f'{OUT}/mfa-setup.png', full_page=True)
    owner.close(); cust.close(); br.close()
print('\n'.join(res)); sys.exit(0 if all(r.startswith('PASS') for r in res) else 1)
