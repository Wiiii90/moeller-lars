import { test, expect } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { createCustomPage, findCustomPage, signIn } from '../../support/admin.mjs';

test('creating an unpublished Page persists across reload without publishing a public route', async ({ page }, testInfo) => {
  await signIn(page);
  await page.goto('/admin/pages');
  // Targeted reruns may reuse the same disposable database.
  const suffix = randomUUID() + '-' + testInfo.repeatEachIndex + '-' + testInfo.retry;
  const title = 'Browser creation ' + suffix;
  const slug = 'browser-creation-' + suffix;

  await createCustomPage(page, title, slug);

  await page.reload();
  await findCustomPage(page, title);
  const publicResponse = await page.request.get('/' + slug, { maxRedirects: 0 });
  expect(publicResponse.status()).toBe(404);
});
