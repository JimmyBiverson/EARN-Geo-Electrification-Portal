// Optional local browser acceptance test. Use a dedicated community or district fixture.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const target = new URL(process.env.EARN_UI_ORIGIN || 'http://127.0.0.1:8124');
assert(['127.0.0.1','localhost'].includes(target.hostname) && !target.username && !target.password);
assert(process.env.EARN_UI_PASSWORD && process.env.EARN_UI_EMAIL?.endsWith('@survey.test'));

(async()=>{
    const browser=await chromium.launch({executablePath:process.env.QA_CHROME || undefined, args:['--enable-unsafe-swiftshader']});
    try{
        const page=await browser.newPage({
            viewport:{width:390,height:844},
            geolocation:{latitude:2.75,longitude:32.29,accuracy:4},
            permissions:['geolocation'],
        });
        const errors=[];
        page.on('pageerror',e=>errors.push(e.message));
        page.setDefaultTimeout(16000);
        await page.goto(target.origin,{waitUntil:'domcontentloaded'});
        await page.locator('input[name=email]').first().fill(process.env.EARN_UI_EMAIL);
        await page.locator('input[name=password]').first().fill(process.env.EARN_UI_PASSWORD);
        await page.locator('form[action$="/login"] button').first().click();
        await page.locator('a[href*="view=field"]').first().click();
        await page.waitForLoadState('domcontentloaded');
        const points=page.locator('[data-point]');
        const read=k=>page.locator('[data-coordinate='+k+']');
        const add=page.locator('#add-point');
        await page.locator('#locate-me').evaluate(e=>e.click());
        await page.waitForFunction(()=>document.querySelector('[data-coordinate=latitude]').value!=='');
        assert.equal(+await read('latitude').first().inputValue(),2.75);
        await add.click();
        assert.equal(await points.count(),1);
        await page.context().setGeolocation({latitude:2.750474,longitude:32.2901,accuracy:3});
        await page.locator('#field-locate').click();
        await page.waitForFunction(()=>document.querySelector('#gps-status').textContent.includes('30'));
        await add.click();
        assert.equal(await points.count(),2);
        assert.equal(+await read('latitude').last().inputValue(),2.750474);
        assert.equal(+await read('accuracy').last().inputValue(),3);
        assert.equal(+await read('latitude').first().inputValue(),2.75);
        await add.click();
        await page.context().setGeolocation({latitude:2.751,longitude:32.29,accuracy:5});
        await page.locator('#field-locate').click();
        await page.waitForFunction(()=>+Array.from(document.querySelectorAll('[data-coordinate=latitude]')).at(-1).value===2.751);
        assert.equal(await points.count(),3);
        await page.locator('#point-format').selectOption({index:1});
        const east=page.locator('[data-axis=east]').last();
        assert.ok(+await east.inputValue()>100000);
        await east.fill('500000');
        assert.equal(await read('accuracy').last().inputValue(),'');
        assert.equal(await read('captured_at').last().inputValue(),'');
        assert.ok(Math.abs(+await read('longitude').last().inputValue()-33)<0.01);
        await page.locator('#point-format').selectOption({index:0});
        assert.equal(await page.locator('.draft-fix:visible').count(),3);
        await page.locator('.map-layers summary').click();
        await page.locator('[data-map-layer=reports]').uncheck();
        assert.equal(await page.locator('.draft-fix:visible').count(),0);
        await page.locator('#all-lines').click();
        await page.locator('#all-lines').click();
        assert.equal(await page.locator('#distribution-2023').isChecked(),false);
        await page.locator('#layer-master').click();
        const count=await page.locator('[data-map-layer]:enabled').count();
        assert.ok(count>=5);
        assert.equal(await page.locator('[data-map-layer]:enabled:checked').count(),count);
        await page.locator('#layer-master').click();
        assert.equal(await page.locator('[data-map-layer]:enabled:checked').count(),0);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth),0);
        assert.deepEqual(errors,[]);
        console.log('GPS-first, row-first, grid editing, manual metadata, layer visibility and phone layout passed.');
    }finally{await browser.close()}
})().catch(e=>{console.error(e.message);process.exitCode=1});
