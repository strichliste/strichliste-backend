import { test, expect } from '@playwright/test';
import { createUser, uniqueName } from './helpers.js';

const devices = {
    phone: {
        viewport: { width: 390, height: 844 },
        isMobile: true,
        hasTouch: true,
    },
    computer: { viewport: { width: 1280, height: 800 } },
};

for (const [device, options] of Object.entries(devices)) {
    test.describe(`"This is me" on a ${device}`, () => {
        test.use(options);

        test('opens my page first, the list stays reachable', async ({
            page,
        }) => {
            const name = uniqueName('me');
            await createUser(page, name);
            const mine = new URL(page.url()).pathname;
            const button = page.getByRole('button', { name: 'This is me' });
            const star = page.locator('h1 .me-star');

            await expect(star).toBeHidden();
            await page.goto(`${mine}?tab=edit`);
            await expect(button).toHaveAttribute('aria-pressed', 'false');
            await button.click();
            await expect(star).toBeVisible();
            await expect(page.locator('.user-receipt')).toContainText(
                'opens your page',
            );

            await page.goto('/');
            await expect(page).toHaveURL(mine);
            // no jump back to the list on this device
            await expect(page.locator('body')).toHaveAttribute(
                'data-idle-timeout-value',
                '0',
            );

            await page.getByRole('link', { name: 'Done' }).click();
            await expect(page).toHaveURL('/user/active');
            await expect(
                page.locator('.user-card', { has: page.locator('.me-star') }),
            ).toContainText(name);

            await page.goto(`${mine}?tab=edit`);
            await expect(button).toHaveAttribute('aria-pressed', 'true');
            await button.click();
            await expect(star).toBeHidden();
            await page.goto('/');
            await expect(page).toHaveURL('/user/active');
        });
    });
}
