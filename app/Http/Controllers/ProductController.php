<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Inertia\Inertia;
use Inertia\Response;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use Illuminate\Http\RedirectResponse;

class ProductController extends Controller
{
    public function index():Response {
        return Inertia::render('Products/Index', [
            'products' => Product::latest()->get(),
        ]);
    }
    public function create():Response {
        return Inertia::render('Products/Create');
    }

    public function store(StoreProductRequest $request): RedirectResponse{
        product::create($request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Produto criado com sucesso!',
        ]);
        return to_route('products.index');
    }
    public function edit(Product $product): Response {
        return Inertia::render('Products/Edit', [
            'product' => $product,
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse {
        $product->update($request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Produto atualizado com sucesso!',
        ]);
        return to_route('products.index');
    }
}
