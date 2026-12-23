<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AvailabilityRequest;
use App\Http\Requests\ToppingRequest;
use App\Models\Topping;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ToppingController extends Controller
{
    public function index(): View
    {
        $toppings = Topping::orderBy('name')->get();

        return view('admin.toppings.index', compact('toppings'));
    }

    public function availability(AvailabilityRequest $request, Topping $topping): JsonResponse
    {
        $topping->update(['is_active' => $request->boolean('active')]);

        return response()->json(['is_active' => $topping->is_active]);
    }

    public function create(): View
    {
        return view('admin.toppings.create', ['topping' => new Topping(['is_active' => true])]);
    }

    public function store(ToppingRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active');

        Topping::create($data);

        return redirect()->route('admin.toppings.index')->with('success', 'Đã thêm topping.');
    }

    public function edit(Topping $topping): View
    {
        return view('admin.toppings.edit', compact('topping'));
    }

    public function update(ToppingRequest $request, Topping $topping): RedirectResponse
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active');

        $topping->update($data);

        return redirect()->route('admin.toppings.index')->with('success', 'Đã cập nhật topping.');
    }

    public function destroy(Topping $topping): RedirectResponse
    {
        $topping->delete();

        return redirect()->route('admin.toppings.index')->with('success', 'Đã xóa topping.');
    }
}
