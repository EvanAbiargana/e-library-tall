<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Cookie;

class LocaleController extends Controller
{
    public function __invoke(string $locale)
    {
        abort_unless(array_key_exists($locale, config('app.available_locales')), 404);

        Cookie::queue(Cookie::forever('locale', $locale));

        return back();
    }
}
