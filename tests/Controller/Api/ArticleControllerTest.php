<?php

namespace App\Tests\Controller\Api;

class ArticleControllerTest extends AbstractApplicationTestCase
{
    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->userId = self::createUserDb('Alice');
    }

    public function testCreateArticle(): void
    {
        $article = $this->requestJson('POST', '/api/article', [
            'name' => '  Club Mate  ', // Spaces are intentional and expected to be trim()ed
            'amount' => 150,
        ]);

        $this->assertIsInt($article['id']);
        $this->assertSame('Club Mate', $article['name']);
        $this->assertSame(150, $article['amount']);
        $this->assertTrue($article['isActive']);
        $this->assertSame(0, $article['usageCount']);
        $this->assertSame([], $article['barcodes']);
        $this->assertSame([], $article['tags']);
        $this->assertNull($article['precursor']);
        $this->assertNotEmpty($article['created']);

        $fetched = $this->requestJson('GET', "/api/article/{$article['id']}");
        $this->assertSame($article['id'], $fetched['id']);
        $this->assertSame('Club Mate', $fetched['name']);
        $this->assertSame(150, $fetched['amount']);
    }

    public function testBuyArticleUpdatePriceAndUndo(): void
    {
        $articleId = $this->createArticleDb('Club Mate', 150);

        $buyData = $this->requestJson('POST', "/api/user/{$this->userId}/transaction", [
            'articleId' => $articleId,
        ]);

        $transactionId = $buyData['id'];
        $this->assertSame(-150, $buyData['amount']);
        $this->assertSame(-150, $buyData['user']['balance']);

        $this->assertUserBalance($this->userId, -150);

        $afterBuy = $this->requestJson('GET', "/api/article/{$articleId}");

        $this->assertSame(1, $afterBuy['usageCount']);

        $updated = $this->requestJson('POST', "/api/article/{$articleId}", [
            'name' => 'Club Mate',
            'amount' => 200,
        ]);

        // a price change edits in place; the purchase keeps the amount it was booked with
        $this->assertSame($articleId, $updated['id']);
        $this->assertSame(200, $updated['amount']);
        $this->assertTrue($updated['isActive']);
        $this->assertNull($updated['precursor']);
        $this->assertSame(1, $updated['usageCount']);
        $this->assertUserBalance($this->userId, -150);

        $undoData = $this->requestJson(
            'DELETE',
            "/api/user/{$this->userId}/transaction/{$transactionId}",
        );
        $this->assertTrue($undoData['isDeleted']);
        $this->assertSame(0, $undoData['user']['balance']);

        $this->assertUserBalance($this->userId, 0);

        $afterUndo = $this->requestJson('GET', "/api/article/{$articleId}");

        $this->assertSame(0, $afterUndo['usageCount']);
    }

    public function testRenamingPurchasedArticleMigratesBarcodesAndTags(): void
    {
        $oldId = $this->createArticleDb('Club Mate', 150);

        $barcode = $this->generateBarcode();
        $this->requestJson('POST', "/api/article/{$oldId}/barcode", ['barcode' => $barcode]);
        $this->requestJson('POST', "/api/article/{$oldId}/tag", ['tag' => 'mate']);
        $this->requestJson('POST', "/api/article/{$oldId}/tag", ['tag' => 'caffeine']);

        // once purchased, a rename creates a new article with a precursor instead of updating in place
        $this->requestJson('POST', "/api/user/{$this->userId}/transaction", ['articleId' => $oldId]);

        $updated = $this->requestJson('POST', "/api/article/{$oldId}", [
            'name' => 'Club Mate Zero',
            'amount' => 200,
        ]);

        $newId = $updated['id'];
        $this->assertNotSame($oldId, $newId);
        $this->assertSame($oldId, $updated['precursor']['id']);

        $newArticle = $this->requestJson('GET', "/api/article/{$newId}");

        $this->assertCount(1, $newArticle['barcodes']);
        $this->assertSame($barcode, $newArticle['barcodes'][0]['barcode']);

        $tags = array_column($newArticle['tags'], 'tag');
        $this->assertEqualsCanonicalizing(['mate', 'caffeine'], $tags);

        $oldArticle = $this->requestJson('GET', "/api/article/{$oldId}");
        $this->assertFalse($oldArticle['isActive']);
        $this->assertSame([], $oldArticle['barcodes']);
        $this->assertSame([], $oldArticle['tags']);
    }

    public function testDeleteArticleRemovesBarcodesButKeepsTags(): void
    {
        $articleId = $this->createArticleDb('Club Mate', 150);
        $barcode = $this->generateBarcode();

        $this->requestJson('POST', "/api/article/{$articleId}/barcode", ['barcode' => $barcode]);
        $this->requestJson('POST', "/api/article/{$articleId}/tag", ['tag' => 'mate']);

        $deleted = $this->requestJson('DELETE', "/api/article/{$articleId}");

        $this->assertFalse($deleted['isActive']);
        $this->assertSame([], $deleted['barcodes']);
        $this->assertCount(1, $deleted['tags']);
        $this->assertSame('mate', $deleted['tags'][0]['tag']);

        $list = $this->requestJson('GET', "/api/article/{$articleId}/barcode");
        $this->assertSame(0, $list['count']);
    }

    public function testSearchByBarcode(): void
    {
        $articleId = $this->createArticleDb('Club Mate', 150);
        $otherId = $this->createArticleDb('Flora Mate', 160);

        $barcode = $this->generateBarcode();
        $otherBarcode = $this->generateBarcode();

        $this->requestJson('POST', "/api/article/{$articleId}/barcode", ['barcode' => $barcode]);
        $this->requestJson('POST', "/api/article/{$otherId}/barcode", ['barcode' => $otherBarcode]);

        // This endpoint is used by the frontend if an article is scanned,
        // the result is then sent to POST /user/<id>/transaction

        $hit = $this->requestJson('GET', '/api/article/search', ['barcode' => $barcode]);
        $this->assertSame(1, $hit['count']);
        $this->assertSame($articleId, $hit['articles'][0]['id']);
        $this->assertSame($barcode, $hit['articles'][0]['barcodes'][0]['barcode']);
    }

    public function testSearchCombinesBarcodeAndTag(): void
    {
        $id = $this->createArticleDb('Club Mate', 150);
        $this->requestJson('POST', "/api/article/$id/barcode", ['barcode' => '4711']);
        $this->requestJson('POST', "/api/article/$id/tag", ['tag' => 'mate']);

        $this->assertSame(1, $this->requestJson('GET', '/api/article/search?barcode=4711&tag=mate')['count']);
        $this->assertSame(0, $this->requestJson('GET', '/api/article/search?barcode=4711&tag=cola')['count']);
    }

    public function testNegativeLimitAndOffsetAreTreatedAsZero(): void
    {
        $this->createArticleDb('Club Mate', 150);

        $this->assertCount(1, $this->requestJson('GET', '/api/article?offset=-5')['articles']);
        $this->assertCount(0, $this->requestJson('GET', '/api/article?limit=-1')['articles']);
        $this->requestJson('GET', '/api/transaction?limit=-1&offset=-5');
    }
}
