<?php

namespace App\Support;

use RuntimeException;

class FetcherOutOfStockException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('app.out_of_stock'));
    }
}
