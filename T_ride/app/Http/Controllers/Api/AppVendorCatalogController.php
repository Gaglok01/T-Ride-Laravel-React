<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AppVendorCatalogController extends Controller
{
    public function store(Request $request)
    {
        $vendor = Vendor::where('user_id', $request->user()->id)->firstOrFail();
        $values = $this->validatedProduct($request, true);
        $requestKey = $request->validate(['request_key' => 'required|alpha_num|max:64'])['request_key'];

        return DB::transaction(function () use ($vendor, $values, $requestKey) {
            Vendor::whereKey($vendor->id)->lockForUpdate()->firstOrFail();
            $existing = Product::where('vendor_id', $vendor->id)
                ->where('catalog_request_key', $requestKey)->first();
            if ($existing) {
                return response()->json(['status' => true, 'data' => $existing]);
            }

            $product = new Product;
            $product->forceFill($values + [
                'vendor_id' => $vendor->id,
                'country' => $vendor->country,
                'city' => $vendor->city,
                'catalog_request_key' => $requestKey,
            ]);
            $product->save();

            return response()->json(['status' => true, 'data' => $product], 201);
        });
    }

    public function update(Request $request, int $id)
    {
        $vendor = Vendor::where('user_id', $request->user()->id)->firstOrFail();
        $values = $this->validatedProduct($request, false);

        return DB::transaction(function () use ($vendor, $id, $values) {
            $product = Product::where('vendor_id', $vendor->id)
                ->whereKey($id)->lockForUpdate()->firstOrFail();

            if (array_key_exists('stock', $values)
                && (int) $product->stock !== (int) $values['expected_stock']) {
                return response()->json([
                    'status' => false,
                    'message' => 'Stock changed. Reopen the product and try again.',
                ], 409);
            }

            $attributes = $values;
            unset($attributes['expected_stock']);
            $product->forceFill($attributes)->save();

            return response()->json(['status' => true, 'data' => $product]);
        });
    }

    public function uploadPhoto(Request $request, int $id)
    {
        $vendor = Vendor::where('user_id', $request->user()->id)->firstOrFail();
        Product::where('vendor_id', $vendor->id)->whereKey($id)->firstOrFail();
        $request->validate([
            'photo' => 'required|file|image|mimes:jpg,jpeg,png,webp|max:3072|dimensions:max_width=4000,max_height=4000',
        ]);

        $file = $request->file('photo');
        $extension = match ($file->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => abort(422, 'Unsupported image format.'),
        };
        $name = bin2hex(random_bytes(20)).'.'.$extension;
        $directory = public_path('uploads/vendor-products');
        $file->move($directory, $name);
        $publicPath = 'uploads/vendor-products/'.$name;

        $previous = null;
        try {
            DB::transaction(function () use ($vendor, $id, $publicPath, &$previous) {
                $locked = Product::where('vendor_id', $vendor->id)
                    ->whereKey($id)->lockForUpdate()->firstOrFail();
                $previous = $locked->image;
                $locked->forceFill(['image' => $publicPath])->save();
            });
        } catch (\Throwable $exception) {
            @unlink(public_path($publicPath));
            throw $exception;
        }

        if (is_string($previous) && preg_match(
            '~^uploads/vendor-products/[A-Za-z0-9]+\.(?:jpg|jpeg|png|webp)$~D',
            $previous
        ) === 1) {
            @unlink(public_path($previous));
        }

        return response()->json(['status' => true, 'data' => ['image' => $publicPath]]);
    }

    private function validatedProduct(Request $request, bool $creating): array
    {
        $rules = [
            'name' => 'required|string|max:255',
            'catalog_category' => 'required|string|max:100',
            'description' => 'nullable|string|max:2000',
            'price' => 'required|numeric|min:0.01|max:99999999.99|decimal:0,2',
            'sale_price' => 'present|nullable|numeric|min:0.01|lt:price|decimal:0,2',
            'is_active' => 'required|boolean',
            'stock' => ($creating ? 'required' : 'sometimes').'|integer|min:0|max:2147483647',
        ];
        if (!$creating) {
            $rules['expected_stock'] = 'required_with:stock|integer|min:0|max:2147483647';
        }

        return $request->validate($rules);
    }
}
