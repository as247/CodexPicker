<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;

class MarkdownPageController extends Controller
{
    public function terms(): View
    {
        return $this->render('terms', 'Terms of Service');
    }

    public function privacy(): View
    {
        return $this->render('privacy', 'Privacy Policy');
    }

    private function render(string $page, string $title): View
    {
        $path = resource_path('md/'.$page.'.md');

        abort_unless(File::exists($path), 404);

        return view('pages.markdown', [
            'title' => $title,
            'contentHtml' => Str::markdown(File::get($path)),
        ]);
    }
}
