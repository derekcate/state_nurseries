<?php

namespace App\Enums;

enum SourceType: string
{
    case Manual = 'manual';
    case Shopify = 'shopify';
    case Woocommerce = 'woocommerce';
    case Pdf = 'pdf';
    case Html = 'html';
}
