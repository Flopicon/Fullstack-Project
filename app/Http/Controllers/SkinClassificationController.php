<?php

namespace App\Http\Controllers;

use App\Models\SkinType;
use App\Models\SkinConcern;

class SkinClassificationController extends Controller
{
    public function skinTypes()
    {
        return response()->json(
            SkinType::orderBy('id')->get()
        );
    }

    public function skinConcerns()
    {
        return response()->json(
            SkinConcern::orderBy('id')->get()
        );
    }
}