import assert from 'node:assert/strict'

export async function checkExperience(page, path, role, check) {
  const viewport = page.viewportSize()
  const narrow = async (selector = 'main h1') => {
    await page.setViewportSize({ width: 360, height: 800 })
    await check(path, selector)
    await page.setViewportSize(viewport)
  }

  if (path === '/' && role === 'patient') {
    await page.locator('.hamburger').click()
    const first = page.locator('#main-nav a').first()
    assert(await first.evaluate(el => document.activeElement === el))
    await page.keyboard.press('Escape')
    assert.equal(await page.locator('.hamburger').getAttribute('aria-expanded'), 'false')
    await page.locator('.mast .language').click()
    assert.equal(await page.locator('html').getAttribute('dir'), 'ltr')
    await page.locator('.mast .language').click()
    await narrow()
    await page.locator('.departments [aria-controls="specialty-list"]').click()
    assert.equal(await page.locator('#specialty-list button').count(), 10)
  }
  if (path === '/admin') {
    await narrow('.dw-overview')
    assert.equal(await page.locator('.dw-key dd').count(), 3)
  }
  if (path === '/doctors') {
    const controls = page.locator('.result-tools button')
    await controls.first().click()
    await controls.last().click()
    const times = await page.locator('.available-slot time').evaluateAll(nodes => nodes.map(n => n.dateTime))
    assert(times.length > 0)
    assert.equal(times.length, await page.locator('.result').count())
    assert.deepEqual(times, [...times].sort())
    await narrow()
    await page.locator('.lookup input').fill('no-match-xyz')
    await page.locator('.results .empty').waitFor()
    await page.locator('.result-title .textlink').click()
    assert.equal(await page.locator('.lookup input').inputValue(), '')
    assert.equal(await page.locator('.result-tools [aria-pressed=true]').count(), 0)
  }
  if (path === '/appointments' && role === 'doctor') {
    await page.locator('.summary button').first().click()
    assert.equal(await page.locator('.lookup select').first().inputValue(), 'scheduled')
    await page.locator('.schedule-result button, .schedule .empty button').first().click()
    assert.equal(await page.locator('.lookup select').first().inputValue(), '')
    for (const i of [1, 2, 0]) {
      await page.locator('.sections button').nth(i).click()
      await narrow()
    }
  }
  if (path === '/profile') {
    const name = page.locator('.profile-fields input').first()
    if (await name.isEnabled()) {
      const initial = await name.inputValue()
      await name.fill('Edited')
      await page.locator('.save-profile button[type=button]').click()
      assert.equal(await name.inputValue(), initial)
    }
    await narrow()
  }
  if (path === '/desk') {
    await page.setViewportSize({width:360, height:800})
    assert(await page.locator('.visit-time strong').evaluateAll(nodes => nodes.every(n => n.getClientRects().length === 1)))
    await page.locator('.desk-search input').fill('no-match-xyz')
    await page.locator('.desk-empty button').click()
    assert.equal(await page.locator('.desk-search input').inputValue(), '')
    if (role === 'manager') {
      for (const i of [1, 2, 3, 0]) {
        await page.locator('.desk-tabs button').nth(i).click()
        await check(path)
      }
    }
    await page.setViewportSize(viewport)
  }
}
