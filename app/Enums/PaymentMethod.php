<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case QR = 'qr';
    case COD = 'cod';
}