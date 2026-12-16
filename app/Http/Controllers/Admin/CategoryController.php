<?php

namespace App\Http\Controllers\Admin;

use App\DataTables\CategoriesDataTable;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class CategoryController extends Controller
{
    public function index(CategoriesDataTable $dataTable)
    {
        return $dataTable->render('admin.categories.index');
    }

    public function create()
    {
        return view('admin.categories.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255', 'unique:categories,name']]);
        try {
            DB::transaction(function () use ($data) {
                $category = Category::create(['name' => $data['name'], 'slug' => Str::slug($data['name'])]);
                ActivityLog::record('create_category', "Menambahkan kategori: {$category->name}");
            });
        } catch (Throwable $e) {
            Log::error('category.store_failed', ['name' => $data['name'], 'by' => auth()->id(), 'error' => $e->getMessage()]);

            return back()->withInput()->with('error', __('Gagal menambahkan kategori. Silakan coba lagi.'));
        }

        Log::info('category.created', ['name' => $data['name'], 'by' => auth()->id()]);

        return redirect()->route('admin.categories.index')->with('success', __('Kategori ditambahkan.'));
    }

    public function edit(Category $category)
    {
        return view('admin.categories.edit', compact('category'));
    }

    public function update(Request $request, Category $category)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255', Rule::unique('categories', 'name')->ignore($category)]]);

        try {
            DB::transaction(function () use ($category, $data) {
                $category->update(['name' => $data['name'], 'slug' => Str::slug($data['name'])]);
                ActivityLog::record('update_category', "Mengubah kategori: {$category->name}");
            });
        } catch (Throwable $e) {
            Log::error('category.update_failed', ['name' => $data['name'], 'by' => auth()->id(), 'error' => $e->getMessage()]);

            return back()->withInput()->with('error', __('Gagal mengubah kategori. Silakan coba lagi.'));
        }

        return redirect()->route('admin.categories.index')->with('success', __('Kategori diperbarui.'));
    }

    public function destroy(Category $category)
    {
        if ($category->books()->withTrashed()->exists()) {
            return back()->with('error', __('Kategori ini masih memiliki buku.'));
        }

        try {
            DB::transaction(function () use ($category) {
                ActivityLog::record('delete_category', "Menghapus kategori: {$category->name}");
                $category->delete();
            });
        } catch (Throwable $e) {
            Log::error('category.delete_failed', ['category_id' => $category->id, 'by' => auth()->id(), 'error' => $e->getMessage()]);

            return back()->with('error', __('Gagal menghapus kategori. Silakan coba lagi.'));
        }

        return back()->with('success', __('Kategori dihapus.'));
    }
}
