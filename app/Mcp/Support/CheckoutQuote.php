<?php

namespace App\Mcp\Support;

use App\Http\Traits\CheckoutTrait;

/** The website and admin checkout calculation, used to preview an order without placing it. */
class CheckoutQuote
{
    use CheckoutTrait;
}
