<?php

namespace App\Http\Controllers\Api;

use App\Helpers\PermissionHelper;
use App\Http\Controllers\Controller;
use App\Models\ExpenseCategory;
use Illuminate\Http\Request;

class ExpenseCategoryController extends Controller
{
    public function index(Request $request)
    {
        if ($response = PermissionHelper::requireAnyAdminPermission($request, [
            'credits.view',
            'credits.create',
            'transactions.view',
            'transactions.create',
        ])) {
            return $response;
        }

        $categories = ExpenseCategory::orderBy('name')->get(['id', 'name']);

        return response()->json($categories);
    }

    public function store(Request $request)
    {
        if ($response = PermissionHelper::requireAnyAdminPermission($request, [
            'credits.create',
            'transactions.create',
        ])) {
            return $response;
        }

        $rawName = $request->input('name');
        $name = is_string($rawName) ? trim($rawName) : '';

        if ($name === '') {
            return response()->json([
                'message' => 'Category name is required.',
                'errors' => ['name' => ['Category name is required.']],
            ], 422);
        }

        if (mb_strlen($name) > 120) {
            return response()->json([
                'message' => 'Category name must not exceed 120 characters.',
                'errors' => ['name' => ['Category name must not exceed 120 characters.']],
            ], 422);
        }

        $exists = ExpenseCategory::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists();
        if ($exists) {
            return response()->json([
                'message' => 'Category already exists.',
                'errors' => ['name' => ['Category already exists.']],
            ], 422);
        }

        $category = ExpenseCategory::create(['name' => $name]);

        return response()->json([
            'id' => $category->id,
            'name' => $category->name,
        ], 201);
    }

    public function destroy(Request $request, $id)
    {
        if ($response = PermissionHelper::requireAnyAdminPermission($request, [
            'credits.create',
            'transactions.create',
            'transactions.delete',
        ])) {
            return $response;
        }

        $category = ExpenseCategory::find($id);
        if (!$category) {
            return response()->json(['message' => 'Category not found.'], 404);
        }

        $category->delete();

        return response()->json(['message' => 'Category deleted successfully.']);
    }
}
