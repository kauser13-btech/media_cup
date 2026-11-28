<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\ParticipantCategory;
use App\Services\Audit\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index(): JsonResponse
    {
        return ApiResponse::ok(CategoryResource::collection(
            ParticipantCategory::query()->withCount('participants')->orderBy('display_order')->get()
        ));
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('participant_categories', 'name')],
            'description' => ['nullable', 'string', 'max:255'],
            'display_order' => ['nullable', 'integer', 'min:0'],
        ]);
        $category = ParticipantCategory::query()->create($data + ['slug' => Str::slug($data['name'])]);
        $audit->log('category.created', $category, new: $data);

        return ApiResponse::created(new CategoryResource($category), 'Category created.');
    }

    public function update(Request $request, ParticipantCategory $category, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100', Rule::unique('participant_categories', 'name')->ignore($category->id)],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'display_order' => ['sometimes', 'integer', 'min:0'],
        ]);
        $original = $category->getAttributes();
        $category->fill($data)->save();
        $audit->logChanges('category.updated', $category, $original);

        return ApiResponse::ok(new CategoryResource($category), 'Category updated.');
    }
}
