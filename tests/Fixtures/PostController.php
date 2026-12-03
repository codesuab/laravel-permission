<?php

namespace Codesuab\Permission\Tests\Fixtures;

use Illuminate\Routing\Controller;

class PostController extends Controller
{
    public function index(): string
    {
        return 'index';
    }

    public function show(): string
    {
        return 'show';
    }

    public function create(): string
    {
        return 'create';
    }

    public function store(): string
    {
        return 'store';
    }

    public function edit(): string
    {
        return 'edit';
    }

    public function update(): string
    {
        return 'update';
    }

    public function destroy(): string
    {
        return 'destroy';
    }
}
