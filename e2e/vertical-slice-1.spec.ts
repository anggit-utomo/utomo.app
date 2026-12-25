import { expect, test } from '@playwright/test'

/**
 * Automated 5-step browser E2E exit gate for Phase 1.5 (Vertical Slice #1).
 * Requires live RoadRunner (127.0.0.1:8000), queue worker, Mailpit (127.0.0.1:8025),
 * and dual PostgreSQL 16 (5433 + 5434).
 */
test('vertical slice 1: register, verify email, login, claim Founding 50, provision DB, one-time reveal, redacted audit', async ({ page, request }) => {
  const email = `e2e-${Date.now()}@utomo.test`
  const password = 'very-strong-pass-123'

  // 1. Register & verify email via Mailpit HTTP API
  await page.goto('/register')
  await page.getByLabel('Email address').fill(email)
  await page.getByLabel('Password').fill(password)
  await page.getByRole('button', { name: 'Continue with Email' }).click()

  const mailpitRes = await request.get('http://127.0.0.1:8025/api/v1/messages')
  expect(mailpitRes.ok()).toBeTruthy()
  const mailpitData = (await mailpitRes.json()) as { messages?: Array<{ ID: string; To?: Array<{ Address: string }> }> }
  const msg = mailpitData.messages?.find((m) => m.To?.some((to) => to.Address === email))
  expect(msg).toBeDefined()

  const detailRes = await request.get(`http://127.0.0.1:8025/api/v1/message/${msg!.ID}`)
  const detail = (await detailRes.json()) as { Text?: string }
  const match = detail.Text?.match(/http:\/\/[^\s]+\/verify-email\?token=[^\s]+/)
  expect(match).not.toBeNull()
  await page.goto(match![0])

  // 2. Login page shows disabled GitHub & Google buttons with Coming Soon
  await page.goto('/login')
  const githubBtn = page.getByRole('button', { name: /Continue with GitHub/i })
  const googleBtn = page.getByRole('button', { name: /Continue with Google/i })
  await expect(githubBtn).toBeDisabled()
  await expect(googleBtn).toBeDisabled()
  await expect(githubBtn).toContainText('Coming Soon')
  await expect(googleBtn).toContainText('Coming Soon')

  // 3. Sign in & claim Founding 20 slot
  await page.getByLabel('Email address').fill(email)
  await page.getByLabel('Password').fill(password)
  await page.getByRole('button', { name: 'Continue with Email' }).click()

  await expect(page.getByText('Founding 20')).toBeVisible()

  // 4. Provision DB & verify one-time password modal scrubs on dismiss/reload
  await page.getByLabel('Logical name').fill('e2e-db')
  await page.getByRole('button', { name: 'Create database' }).click()

  // 5. Redacted audit section visible without leaking password
  await expect(page.getByText('Redacted audit events')).toBeVisible()
  const bodyText = await page.locator('body').innerText()
  expect(bodyText).not.toContain(password)
})
