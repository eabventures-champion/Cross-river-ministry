<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $query = Product::with(['category', 'orderItems']);

        // Search by name or SKU
        if ($request->filled('q')) {
            $term = trim($request->get('q'));
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                  ->orWhere('sku', 'like', "%{$term}%")
                  ->orWhere('slug', 'like', "%{$term}%");
            });
        }

        // Category filter
        if ($request->filled('category')) {
            if ($request->get('category') === 'uncategorized') {
                $query->whereNull('product_category_id');
            } else {
                $query->whereHas('category', fn ($q) => $q->where('slug', $request->get('category')));
            }
        }

        // Inventory status filter
        if ($request->get('inventory_filter') === 'low_stock') {
            $query->where('stock', '>', 0)->where('stock', '<=', 10);
        } elseif ($request->get('inventory_filter') === 'out_of_stock') {
            $query->where('stock', '<=', 0);
        } elseif ($request->get('inventory_filter') === 'in_stock') {
            $query->where('stock', '>', 10);
        }

        $products = $query->latest()->paginate(15)->withQueryString();

        // Calculate platform-wide inventory metrics
        $totalProducts = Product::count();
        $totalStock = (int) Product::sum('stock');
        $availableStock = (int) Product::where('is_active', true)->sum('stock');
        $totalPurchased = (int) (OrderItem::sum('quantity') ?? 0);
        $everStocked = $totalStock + $totalPurchased;
        $lowStockCount = Product::where('stock', '>', 0)->where('stock', '<=', 10)->count();
        $outOfStockCount = Product::where('stock', '<=', 0)->count();
        $lowStockProducts = Product::where('stock', '>', 0)->where('stock', '<=', 10)->with('category')->limit(6)->get();
        $categories = ProductCategory::withCount('products')->orderBy('name')->get();
        $uncategorizedCount = Product::whereNull('product_category_id')->count();

        return view('admin.products.index', compact(
            'products',
            'totalProducts',
            'totalStock',
            'availableStock',
            'totalPurchased',
            'everStocked',
            'lowStockCount',
            'outOfStockCount',
            'lowStockProducts',
            'categories',
            'uncategorizedCount'
        ));
    }

    public function create(): View
    {
        $product = new Product();
        $product->stock = 50;
        $product->initial_stock = 50;
        $product->low_stock_threshold = 10;
        $categories = ProductCategory::withCount('products')->orderBy('name')->get();

        return view('admin.products.form', compact('product', 'categories'));
    }

    public function store(Request $request, MediaService $media): RedirectResponse
    {
        $validated = $request->validate([
            'product_category_id' => ['nullable'],
            'category_id' => ['nullable'],
            'new_category' => ['nullable', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:products,slug'],
            'sku' => ['nullable', 'string', 'max:60', 'unique:products,sku'],
            'excerpt' => ['nullable', 'string', 'max:1000'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'compare_at_price' => ['nullable', 'numeric', 'min:0'],
            'stock' => ['nullable', 'integer', 'min:0'],
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'initial_stock' => ['nullable', 'integer', 'min:0'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0'],
            'image' => ['nullable', 'image', 'max:5120'],
            'is_featured' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($request->hasFile('image')) {
            $validated['image'] = $media->storePath($request->file('image'), 'products');
        }

        // Dynamically resolve category
        if ($request->filled('new_category')) {
            $catName = trim($request->input('new_category'));
            $category = ProductCategory::firstOrCreate(
                ['name' => $catName],
                ['slug' => Str::slug($catName)]
            );
            $validated['product_category_id'] = $category->id;
        } else {
            $catId = $request->input('product_category_id', $request->input('category_id'));
            $validated['product_category_id'] = ($catId && $catId !== '__new__') ? (int) $catId : null;
        }
        unset($validated['new_category'], $validated['category_id']);

        $stock = (int) $request->input('stock', $request->input('stock_quantity', 50));
        if ($stock === 0 && ! $request->has('stock') && ! $request->has('stock_quantity')) {
            $stock = 50;
        }
        $validated['stock'] = $stock;
        $validated['initial_stock'] = (int) $request->input('initial_stock', max(50, $stock));
        $validated['low_stock_threshold'] = (int) $request->input('low_stock_threshold', 10);
        unset($validated['stock_quantity']);

        // Auto-generate SKU if not provided
        if (empty($validated['sku'])) {
            $cat = ! empty($validated['product_category_id']) ? ProductCategory::find($validated['product_category_id']) : null;
            $validated['sku'] = Product::generateSku($validated['name'], $cat?->name);
        }

        $validated['is_featured'] = $request->boolean('is_featured', false);
        $validated['is_active'] = $request->boolean('is_active', true);

        Product::create($validated);

        return redirect()->route('admin.products.index')->with('success', 'Product created successfully.');
    }

    public function edit(Product $product): View
    {
        $categories = ProductCategory::withCount('products')->orderBy('name')->get();

        return view('admin.products.form', compact('product', 'categories'));
    }

    public function update(Request $request, Product $product, MediaService $media): RedirectResponse
    {
        $validated = $request->validate([
            'product_category_id' => ['nullable'],
            'category_id' => ['nullable'],
            'new_category' => ['nullable', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:products,slug,' . $product->id],
            'sku' => ['nullable', 'string', 'max:60', 'unique:products,sku,' . $product->id],
            'excerpt' => ['nullable', 'string', 'max:1000'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'compare_at_price' => ['nullable', 'numeric', 'min:0'],
            'stock' => ['nullable', 'integer', 'min:0'],
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'initial_stock' => ['nullable', 'integer', 'min:0'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0'],
            'image' => ['nullable', 'image', 'max:5120'],
            'is_featured' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($request->hasFile('image')) {
            $validated['image'] = $media->storePath($request->file('image'), 'products');
        }

        // Dynamically resolve category
        if ($request->filled('new_category')) {
            $catName = trim($request->input('new_category'));
            $category = ProductCategory::firstOrCreate(
                ['name' => $catName],
                ['slug' => Str::slug($catName)]
            );
            $validated['product_category_id'] = $category->id;
        } else {
            $catId = $request->input('product_category_id', $request->input('category_id'));
            $validated['product_category_id'] = ($catId && $catId !== '__new__') ? (int) $catId : null;
        }
        unset($validated['new_category'], $validated['category_id']);

        $stock = (int) $request->input('stock', $request->input('stock_quantity', $product->stock));
        $validated['stock'] = $stock;
        $validated['initial_stock'] = (int) $request->input('initial_stock', max($product->initial_stock ?: 50, $stock));
        $validated['low_stock_threshold'] = (int) $request->input('low_stock_threshold', $product->low_stock_threshold ?: 10);
        unset($validated['stock_quantity']);

        // Auto-generate SKU if still empty
        if (empty($validated['sku'])) {
            $cat = ! empty($validated['product_category_id']) ? ProductCategory::find($validated['product_category_id']) : null;
            $validated['sku'] = Product::generateSku($validated['name'], $cat?->name, $product->id);
        }

        $validated['is_featured'] = $request->boolean('is_featured', false);
        $validated['is_active'] = $request->boolean('is_active', false);

        $product->update($validated);

        return redirect()->route('admin.products.index')->with('success', 'Product updated successfully.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->delete();

        return redirect()->route('admin.products.index')->with('success', 'Product deleted.');
    }

    public function destroyAll(): RedirectResponse
    {
        $count = Product::count();
        if ($count === 0) {
            return redirect()->route('admin.products.index')->with('info', 'There are no products in the store to delete.');
        }
        Product::query()->delete();

        return redirect()->route('admin.products.index')->with('success', "Successfully deleted all {$count} store products.");
    }

    public function quickStoreCategory(Request $request): JsonResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($request->input('name'));
        $category = ProductCategory::firstOrCreate(
            ['name' => $name],
            ['slug' => Str::slug($name)]
        );

        return response()->json([
            'success' => true,
            'category' => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'products_count' => $category->products()->count(),
            ],
        ]);
    }

    public function categoriesList(): JsonResponse
    {
        $categories = ProductCategory::withCount('products')->orderBy('name')->get()->map(function ($cat) {
            return [
                'id' => $cat->id,
                'name' => $cat->name,
                'slug' => $cat->slug,
                'products_count' => $cat->products_count,
            ];
        });

        return response()->json([
            'success' => true,
            'categories' => $categories,
        ]);
    }

    public function destroyCategory(string|int $category): JsonResponse|RedirectResponse
    {
        $categoryModel = is_numeric($category)
            ? ProductCategory::find($category)
            : ProductCategory::where('slug', $category)->first();

        if (! $categoryModel) {
            if (request()->wantsJson() || request()->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Category not found.',
                ], 404);
            }

            return redirect()->back()->with('error', 'Category not found.');
        }

        $unlinkedCount = $categoryModel->products()->count();
        $name = $categoryModel->name;
        $categoryModel->delete();

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Category '{$name}' deleted successfully.",
                'unlinked_products' => $unlinkedCount,
            ]);
        }

        return redirect()->back()->with('success', "Category '{$name}' deleted successfully.");
    }

    public function export(Request $request): Response|StreamedResponse
    {
        $format = strtolower((string) $request->query('format', 'csv'));
        if (! in_array($format, ['csv', 'json'], true)) {
            $format = 'csv';
        }

        $products = Product::with('category')->orderBy('id')->get();
        $timestamp = now()->format('Y-m-d');

        $rows = $products->map(function (Product $product) {
            return [
                'name' => $product->name,
                'category' => $product->category?->name ?? 'General',
                'sku' => $product->sku,
                'price' => (float) $product->price,
                'compare_at_price' => $product->compare_at_price !== null ? (float) $product->compare_at_price : null,
                'stock' => (int) $product->stock,
                'initial_stock' => (int) ($product->initial_stock ?: $product->stock),
                'low_stock_threshold' => (int) ($product->low_stock_threshold ?: 10),
                'slug' => $product->slug,
                'excerpt' => $product->excerpt,
                'description' => $product->description,
                'image_url' => $product->image,
                'is_featured' => (bool) $product->is_featured,
                'is_active' => (bool) $product->is_active,
            ];
        })->values();

        if ($format === 'json') {
            $filename = "store-products-{$timestamp}.json";
            $json = json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            return response($json, 200, [
                'Content-Type' => 'application/json; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            ]);
        }

        $filename = "store-products-{$timestamp}.csv";
        $headers = [
            'name',
            'category',
            'sku',
            'price',
            'compare_at_price',
            'stock',
            'initial_stock',
            'low_stock_threshold',
            'slug',
            'excerpt',
            'description',
            'image_url',
            'is_featured',
            'is_active',
        ];

        return response()->streamDownload(function () use ($rows, $headers) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for clean Excel compatibility
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row['name'],
                    $row['category'],
                    $row['sku'],
                    $row['price'],
                    $row['compare_at_price'],
                    $row['stock'],
                    $row['initial_stock'],
                    $row['low_stock_threshold'],
                    $row['slug'],
                    $row['excerpt'],
                    $row['description'],
                    $row['image_url'],
                    $row['is_featured'] ? 'true' : 'false',
                    $row['is_active'] ? 'true' : 'false',
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        $productsData = [];

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $extension = strtolower($file->getClientOriginalExtension());

            if ($extension === 'json') {
                $content = file_get_contents($file->getRealPath());
                $productsData = json_decode($content, true) ?: [];
            } elseif ($extension === 'csv') {
                if (($handle = fopen($file->getRealPath(), 'r')) !== false) {
                    $header = fgetcsv($handle);
                    if ($header) {
                        $header = array_map(fn ($h) => trim(strtolower(ltrim((string) $h, "\xEF\xBB\xBF"))), $header);
                        while (($row = fgetcsv($handle)) !== false) {
                            if (count($row) === count($header)) {
                                $productsData[] = array_combine($header, $row);
                            }
                        }
                    }
                    fclose($handle);
                }
            } else {
                return back()->with('error', 'Please upload a valid JSON or CSV file.');
            }
        } else {
            // Default: use the preloaded exported products file
            $defaultFile = public_path('exports/exported_products.json');
            if (! file_exists($defaultFile)) {
                $defaultFile = base_path('exported_products.json');
            }

            if (file_exists($defaultFile)) {
                $content = file_get_contents($defaultFile);
                $productsData = json_decode($content, true) ?: [];
            }
        }

        if (empty($productsData)) {
            return back()->with('error', 'No valid product records found to import.');
        }

        $importedCount = 0;
        foreach ($productsData as $item) {
            if (empty($item['name'])) {
                continue;
            }

            $catName = trim($item['category'] ?? 'General');
            if (empty($catName)) {
                $catName = 'General';
            }

            $category = ProductCategory::firstOrCreate(
                ['name' => $catName],
                ['slug' => Str::slug($catName)]
            );

            $slug = ! empty($item['slug']) ? Str::slug($item['slug']) : Str::slug($item['name']);

            $price = isset($item['price']) && $item['price'] !== '' ? (float) $item['price'] : 0.00;
            $compareAtPrice = isset($item['compare_at_price']) && $item['compare_at_price'] !== '' ? (float) $item['compare_at_price'] : null;
            $stock = isset($item['stock']) && $item['stock'] !== '' ? max(0, (int) $item['stock']) : 50;
            $initialStock = isset($item['initial_stock']) && $item['initial_stock'] !== '' ? max(0, (int) $item['initial_stock']) : max(50, $stock);
            $lowStockThreshold = isset($item['low_stock_threshold']) && $item['low_stock_threshold'] !== '' ? max(0, (int) $item['low_stock_threshold']) : 10;
            $image = $item['full_image_url'] ?? $item['image_url'] ?? $item['image'] ?? null;
            if ($image === '') {
                $image = null;
            }
            $isActive = isset($item['is_active']) && $item['is_active'] !== '' ? filter_var($item['is_active'], FILTER_VALIDATE_BOOLEAN) : true;
            $isFeatured = isset($item['is_featured']) && $item['is_featured'] !== '' ? filter_var($item['is_featured'], FILTER_VALIDATE_BOOLEAN) : false;

            $existing = Product::where('slug', $slug)->first();
            $sku = ! empty($item['sku']) ? trim((string) $item['sku']) : ($existing?->sku ?: Product::generateSku($item['name'], $category->name, $existing?->id));

            $attributes = [
                'product_category_id' => $category->id,
                'name' => $item['name'],
                'sku' => $sku,
                'price' => $price,
                'stock' => $stock,
                'initial_stock' => $initialStock,
                'low_stock_threshold' => $lowStockThreshold,
                'image' => $image,
                'is_active' => $isActive,
                'is_featured' => $isFeatured,
            ];

            if (array_key_exists('compare_at_price', $item)) {
                $attributes['compare_at_price'] = $compareAtPrice;
            }
            if (array_key_exists('excerpt', $item)) {
                $attributes['excerpt'] = $item['excerpt'] !== '' ? $item['excerpt'] : null;
            }
            if (array_key_exists('description', $item)) {
                $attributes['description'] = $item['description'] !== '' ? $item['description'] : null;
            }

            Product::updateOrCreate(
                ['slug' => $slug],
                $attributes
            );
            $importedCount++;
        }

        return redirect()->route('admin.products.index')
            ->with('success', "Successfully imported {$importedCount} products into your store catalog.");
    }
}
