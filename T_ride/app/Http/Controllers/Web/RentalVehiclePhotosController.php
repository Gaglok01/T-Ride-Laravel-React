<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\RentableItem;
use App\Models\RentalOwnerProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RentalVehiclePhotosController extends Controller
{
    private const MAX_PHOTOS = 5;

    private function ownerItem(Request $request, int $id): RentableItem
    {
        return RentableItem::query()
            ->where('owner_id', $request->user('web')->id)
            ->findOrFail($id);
    }

    private function approvedOwner(Request $request): void
    {
        abort_unless(
            RentalOwnerProfile::query()
                ->where('user_id', $request->user('web')->id)
                ->where('verification_status', 'approved')
                ->exists(),
            403,
            'Approved rental owner required.'
        );
    }

    private function paths(RentableItem $item): array
    {
        return array_values(array_filter(
            $item->images ?? [],
            fn ($path) =>
                is_string($path) &&
                preg_match(
                    '#^rental-vehicle-photos/[0-9]+/[a-f0-9-]{36}\.webp$#',
                    $path
                )
        ));
    }

    public function index(Request $request, int $id)
    {
        $item = $this->ownerItem($request, $id);

        return response()->json([
            'status' => true,
            'data' => array_map(
                fn ($path) => [
                    'id' => basename($path),
                    'url' => route(
                        'rental.owner.vehicle.photos.view',
                        ['id' => $item->id, 'photo' => basename($path)]
                    ),
                ],
                $this->paths($item)
            ),
        ]);
    }

    public function upload(Request $request, int $id)
    {
        $this->approvedOwner($request);

        $data = $request->validate([
            'photo' => [
                'required',
                'file',
                'image',
                'mimes:jpeg,png,webp',
                'max:5120',
            ],
        ]);

        $file = $data['photo'];

        $info = @getimagesize($file->getRealPath());

        if (
            !$info ||
            $info[0] < 100 ||
            $info[1] < 100 ||
            $info[0] > 6000 ||
            $info[1] > 6000
        ) {
            throw ValidationException::withMessages([
                'photo' => ['Invalid image dimensions.'],
            ]);
        }

        $mime = $info['mime'] ?? '';

        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($file->getRealPath()),
            'image/png' => @imagecreatefrompng($file->getRealPath()),
            'image/webp' => @imagecreatefromwebp($file->getRealPath()),
            default => false,
        };

        if (!$image) {
            throw ValidationException::withMessages([
                'photo' => ['Unable to decode image.'],
            ]);
        }

        try {
            $width = imagesx($image);
            $height = imagesy($image);

            $scale = min(1, 1800 / max($width, $height));
            $newWidth = max(1, (int) round($width * $scale));
            $newHeight = max(1, (int) round($height * $scale));

            $output = imagecreatetruecolor($newWidth, $newHeight);

            imagecopyresampled(
                $output,
                $image,
                0, 0, 0, 0,
                $newWidth, $newHeight,
                $width, $height
            );

            ob_start();
            $encoded = imagewebp($output, null, 82);
            $bytes = ob_get_clean();

            imagedestroy($output);

            if (!$encoded || !$bytes) {
                abort(422, 'Image processing failed.');
            }
        } finally {
            imagedestroy($image);
        }

        $path = null;

        try {
            $result = DB::transaction(function () use (
                $request,
                $id,
                $bytes,
                &$path
            ) {
                $item = RentableItem::query()
                    ->where('owner_id', $request->user('web')->id)
                    ->lockForUpdate()
                    ->findOrFail($id);

                abort_if(
                    $item->bookings()->exists(),
                    409,
                    'Vehicle has booking history.'
                );

                $photos = $this->paths($item);

                abort_if(
                    count($photos) >= self::MAX_PHOTOS,
                    422,
                    'Maximum five photos allowed.'
                );

                $path = 'rental-vehicle-photos/'
                    . $item->id . '/'
                    . Str::uuid() . '.webp';

                if (!Storage::disk('local')->put($path, $bytes)) {
                    abort(500, 'Photo storage failed.');
                }

                $photos[] = $path;

                $item->images = $photos;
                $item->approval_status = 'pending';
                $item->approved_at = null;
                $item->status = 'unavailable';
                $item->save();

                return $item;
            }, 3);
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }

            throw $e;
        }

        return response()->json([
            'status' => true,
            'message' => 'Photo uploaded; administrator review required.',
            'count' => count($this->paths($result)),
        ], 201);
    }

    public function view(Request $request, int $id, string $photo)
    {
        $item = $this->ownerItem($request, $id);

        abort_unless(
            preg_match('/^[a-f0-9-]{36}\.webp$/', $photo),
            404
        );

        $path = 'rental-vehicle-photos/'
            . $item->id . '/'
            . $photo;

        abort_unless(
            in_array($path, $this->paths($item), true),
            404
        );

        abort_unless(
            Storage::disk('local')->exists($path),
            404
        );

        return response()->file(
            Storage::disk('local')->path($path),
            [
                'Content-Type' => 'image/webp',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    public function remove(Request $request, int $id, string $photo)
    {
        $this->approvedOwner($request);

        $path = DB::transaction(function () use ($request, $id, $photo) {
            $item = RentableItem::query()
                ->where('owner_id', $request->user('web')->id)
                ->lockForUpdate()
                ->findOrFail($id);

            abort_if(
                $item->bookings()->exists(),
                409,
                'Vehicle has booking history.'
            );

            $path = 'rental-vehicle-photos/'
                . $item->id . '/'
                . $photo;

            $photos = $this->paths($item);

            abort_unless(in_array($path, $photos, true), 404);

            $item->images = array_values(
                array_filter(
                    $photos,
                    fn ($current) => $current !== $path
                )
            );

            $item->approval_status = 'pending';
            $item->approved_at = null;
            $item->status = 'unavailable';
            $item->save();

            return $path;
        }, 3);

        // Keep removed bytes for later garbage collection rather
        // than deleting immediately during concurrent requests.

        return response()->json([
            'status' => true,
            'message' => 'Photo removed from listing.',
        ]);
    }
}
