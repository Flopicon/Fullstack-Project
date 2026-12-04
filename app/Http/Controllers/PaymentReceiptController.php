<?php

namespace App\Http\Controllers;

use App\Services\PaymentReceiptService;
use Illuminate\Http\Request;

class PaymentReceiptController extends Controller
{
    public function download(
        Request $request,
        int $id,
        PaymentReceiptService $service
    ) {
        return $service->download(
            $request->user(),
            $id
        );
    }
}