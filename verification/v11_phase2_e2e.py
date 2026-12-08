# Usage: php artisan migrate on a scratch SQLite DB, seed a company "demo" (maintenance_portal on) with admin@example.test,
# a property/unit B-101, tenant, cash account and two tickets; run php artisan serve --port=8767; then: python3 verification/v11_phase2_e2e.py docs/v11-phase2
# V11 Phase 2 browser verification (desktop 1366 + mobile 390, light + dark).
import sys, re
from playwright.sync_api import sync_playwright
B = 'http://127.0.0.1:8767'; OUT = sys.argv[1] if len(sys.argv) > 1 else '.'
res = []
def ok(n, c): res.append(('PASS ' if c else 'FAIL ') + n)
with sync_playwright() as p:
    br = p.chromium.launch()
    for vp, label in [({'width': 1366, 'height': 900}, 'desktop'), ({'width': 390, 'height': 844}, 'mobile')]:
        ctx = br.new_context(viewport=vp, locale='ar'); pg = ctx.new_page(); errs = []
        pg.on('pageerror', lambda e: errs.append(str(e)))
        pg.on('console', lambda m: errs.append(m.text) if m.type == 'error' and 'ERR_TUNNEL' not in m.text else None)
        pg.on('dialog', lambda d: d.accept())
        pg.goto(B + '/login'); pg.fill('input[name=email]', 'admin@example.test'); pg.fill('input[name=password]', 'OnlyForTests.99')
        with pg.expect_navigation(): pg.click('button[type=submit]')
        def overflow(): return pg.evaluate('document.documentElement.scrollWidth<=document.documentElement.clientWidth+1')
        if label == 'desktop':
            # Create a 2-year lease paid quarterly through the real form.
            pg.goto(B + '/leases/create'); pg.wait_for_load_state('networkidle')
            pg.select_option('select[name=unit_id]', label=None, index=1)
            pg.select_option('select[name=contact_id]', index=1)
            pg.fill('input[name=contract_number]', 'E2E-2Y')
            pg.fill('input[name=starts_on]', '2026-12-01'); pg.fill('input[name=ends_on]', '2028-11-30')
            pg.fill('input[name=rent_amount]', '3000'); pg.select_option('select[name=billing_cycle]', 'quarterly'); pg.select_option('select[name=status]', 'active')
            with pg.expect_navigation(): pg.locator('form[action$="/leases"] button[type=submit]').click()
            ok('lease created via form → schedule of 8 quarterly installments', pg.locator('#schedTitle').count() == 1 and pg.locator('table.data-table tbody tr').count() == 8)
            with pg.expect_navigation(): pg.locator('text=إصدار فاتورة').first.click()
            ok('issue first installment as invoice', 'تم إصدار الفاتورة' in pg.content())
            pg.locator('details.v11-more summary').click()
            ok('custom schedule editor shows running total', pg.locator('[data-sum]').inner_text() == '21000.000')
            pg.screenshot(path=OUT + '/lease-schedule.png', full_page=True)
        pg.goto(B + '/maintenance'); pg.wait_for_load_state('networkidle')
        ok(label + ': maintenance board lists open tickets', 'تسريب في المطبخ' in pg.content() and 'صيانة المصعد' in pg.content())
        ok(label + ': board no overflow', overflow())
        if label == 'desktop':
            pg.click('text=تسريب في المطبخ'); pg.wait_for_load_state('networkidle')
            pg.select_option('#mtStatus', 'in_progress'); pg.fill('#mtNote', 'تم إرسال الفني')
            with pg.expect_navigation(): pg.click('form[action*="/maintenance/"] button[type=submit]')
            ok('ticket status change logged in timeline', 'تم إرسال الفني' in pg.locator('.v11-timeline').inner_text())
            pg.screenshot(path=OUT + '/maintenance-ticket.png', full_page=True)
        for tab in ['company', 'methods', 'currency', 'lists', 'modules', 'printing']:
            pg.goto(B + '/settings?tab=' + tab); pg.wait_for_load_state('networkidle')
            ok(f'{label}: settings/{tab} renders without overflow', pg.locator('.page-heading h1').count() == 1 and overflow())
        if label == 'desktop':
            pg.goto(B + '/settings?tab=methods')
            pg.fill('form[action$="/settings/payment-methods"] input[name=name]', 'شيك')
            pg.select_option('form[action$="/settings/payment-methods"] select[name=account_type]', 'any')
            with pg.expect_navigation(): pg.click('form[action$="/settings/payment-methods"] button')
            ok('payment method added from UI', 'تمت إضافة طريقة الدفع' in pg.content())
            pg.screenshot(path=OUT + '/settings-methods.png', full_page=True)
            pg.goto(B + '/settings/print-templates/new'); pg.wait_for_load_state('networkidle')
            pg.select_option('[data-preset]', '241x140')
            with pg.expect_navigation(): pg.click('[data-tpl-form] button[type=submit]')
            ok('print template saved with dot-matrix paper preset', 'تم حفظ القالب' in pg.content() and float(pg.input_value('[data-w]')) == 241.0)
            # Quick receipt → preprinted
            pg.goto(B + '/quick-receipt?contact=1'); pg.wait_for_load_state('networkidle')
            ok('quick receipt offers the new payment method', 'شيك' in pg.inner_html('#qrMethod'))
            pg.fill('#qrAmount', '1250')
            with pg.expect_navigation(): pg.click('.v11-qr-submit button')
            rid = re.search(r'/quick-receipt/(\d+)', pg.url).group(1)
            pg.goto(B + f'/quick-receipt/{rid}/preprinted'); pg.wait_for_load_state('networkidle')
            ok('preprinted page prints amount in words at template size', 'ألف ومائتان وخمسون' in pg.content() and 'size:241mm 140mm' in pg.content())
            pg.screenshot(path=OUT + '/preprinted.png', full_page=True)
            pg.goto(B + f'/quick-receipt/{rid}'); pg.fill('#voidReason', 'اختبار الإلغاء من المتصفح')
            with pg.expect_navigation(): pg.click('form[action$="/void"] button')
            ok('void from browser shows voided receipt', 'سند ملغى' in pg.content())
        pg.goto(B + '/c/demo/maintenance'); pg.wait_for_load_state('networkidle')
        ok(label + ': tenant portal form, no unit revealed', pg.locator('#phone').count() == 1 and 'B-101' not in pg.content() and overflow())
        if label == 'mobile':
            pg.screenshot(path=OUT + '/portal-mobile.png', full_page=True)
            pg.goto(B + '/leases'); pg.evaluate("document.documentElement.dataset.theme='dark'")
            ok('mobile: leases alert chips, no overflow', pg.locator('.v11-chip').count() >= 4 and overflow())
            pg.goto(B + '/dashboard'); pg.wait_for_load_state('networkidle')
            pg.evaluate("localStorage.setItem('asab-ui-theme','dark')"); pg.reload(); pg.wait_for_load_state('networkidle')
            ok('mobile dark: dashboard no overflow', overflow())
            pg.screenshot(path=OUT + '/dashboard-mobile-dark.png', full_page=False)
        ok(label + ': no JS errors ' + str(errs[:2]), not errs)
        ctx.close()
    br.close()
print('\n'.join(res)); sys.exit(0 if all(r.startswith('PASS') for r in res) else 1)
