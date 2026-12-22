import { test, expect } from '@playwright/test';
import { createUser, uniqueName } from './helpers.js';

test.describe('navigation, search and statistics', () => {
    test('header nav reaches every section', async ({ page }) => {
        await page.goto('/user/active');
        await page
            .getByRole('navigation', { name: 'Main navigation' })
            .getByRole('link', { name: 'Article List' })
            .click();
        await expect(page).toHaveURL(/articles\/active/);
        await page
            .getByRole('navigation', { name: 'Main navigation' })
            .getByRole('link', { name: 'Split Invoice' })
            .click();
        await expect(
            page.getByRole('heading', { name: 'Split Invoice' }),
        ).toBeVisible();
        await page
            .getByRole('navigation', { name: 'Main navigation' })
            .getByRole('link', { name: 'Statistics' })
            .click();
        await expect(page).toHaveURL(/statistics$/);
    });

    test('header search finds users and articles', async ({ page }) => {
        const name = uniqueName('findme');
        await createUser(page, name);

        const search = page.getByRole('search').getByRole('textbox');
        await search.fill(name.slice(0, 12));
        await page
            .getByRole('search')
            .getByRole('button', { name: 'Search' })
            .click();
        await expect(
            page.getByRole('link', { name: new RegExp(name) }),
        ).toBeVisible();

        await search.fill('Club');
        await page
            .getByRole('search')
            .getByRole('button', { name: 'Search' })
            .click();
        await expect(
            page.getByRole('link', { name: /Club Mate/ }),
        ).toBeVisible();
    });

    test('statistics pages render KPIs, charts fall back to tables, top sellers listed', async ({
        page,
    }) => {
        const name = uniqueName('metric');
        await createUser(page, name);
        await page
            .getByRole('group', { name: 'Deposit' })
            .getByRole('button', { name: '+€1.00' })
            .click();
        await page.getByRole('link', { name: 'Buy article' }).click();
        await page.getByRole('button', { name: /Beer/ }).click();

        await page.goto('/statistics');
        await expect(page.locator('.kpi')).toHaveCount(3);
        await expect(
            page.getByRole('heading', { name: /Top sellers/ }),
        ).toBeVisible();
        await expect(
            page.locator('table.metrics-table').first(),
        ).toBeAttached();

        await page.goto('/user/active');
        await page.getByRole('link', { name: name }).click();
        await page.getByRole('link', { name: 'My statistics' }).click();
        await expect(
            page.getByRole('heading', {
                name: new RegExp(`Statistics · ${name}`),
            }),
        ).toBeVisible();
        await expect(
            page.getByText('Reverted transactions are not counted here.'),
        ).toBeVisible();
    });

    test('footer shows the version', async ({ page }) => {
        await page.goto('/user/active');
        await expect(page.locator('.app-footer')).toContainText(
            /strichliste v\S+/,
        );
    });

    test('every page has the same width and title position', async ({
        page,
    }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await createUser(page, uniqueName('width'));
        const user = new URL(page.url()).pathname;
        const edges = new Set();
        for (const path of [
            '/user/active',
            '/user/active/add',
            user,
            `${user}/edit`,
            `${user}/transactions`,
            '/articles/active',
            '/articles/add',
            '/articles/1/edit',
            '/split-invoice',
            '/statistics',
        ]) {
            await page.goto(path);
            edges.add(
                await page.locator('main').evaluate((main) => {
                    const boxes = [...main.children]
                        .map((el) => el.getBoundingClientRect())
                        .filter((box) => box.height > 0);
                    const left = Math.min(...boxes.map((box) => box.left));
                    const right = Math.max(...boxes.map((box) => box.right));
                    const title = main
                        .querySelector('h1')
                        .getBoundingClientRect();
                    const content = main
                        .querySelector('.page-header, .user-hero')
                        .nextElementSibling.getBoundingClientRect();
                    return [
                        left,
                        right,
                        title.top + title.height / 2,
                        content.top,
                    ]
                        .map(Math.round)
                        .join(' ');
                }),
            );
        }
        expect([...edges]).toHaveLength(1);
    });
});
