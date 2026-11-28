<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Support\AppLayout;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AssessmentQuestionController extends Controller
{
    public function index(Request $request): View
    {
        return $this->page($request, 'index');
    }

    public function create(Request $request): View
    {
        return $this->page($request, 'form');
    }

    public function show(Request $request, string $question): View
    {
        return $this->page($request, 'show', $question);
    }

    public function edit(Request $request, string $question): View
    {
        return $this->page($request, 'form', $question);
    }

    private function page(Request $request, string $view, ?string $questionId = null): View
    {
        return view('admin.assessment.'.$view, [...AppLayout::data($request->user('web')), 'questionId' => $questionId]);
    }
}
