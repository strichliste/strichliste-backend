<?php

namespace App\Exception;

use App\Entity\Barcode;

class ArticleBarcodeAlreadyExistsException extends ApiException
{
    public function __construct(public readonly Barcode $barcode)
    {
        $article = $barcode->getArticle();

        parent::__construct(sprintf("Active article '%s' (%d) with barcode '%s' already exists.", $article->getName(),
            $article->getId(), $barcode->getBarcode()), 409);
    }
}
