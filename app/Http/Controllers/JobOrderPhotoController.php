<?php

namespace App\Http\Controllers;

use App\Models\JobOrder;
use App\Models\JobOrderPhoto;
use App\Models\Scopes\OrganizationScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JobOrderPhotoController extends Controller
{
    public function __invoke(Request $request, JobOrderPhoto $photo): StreamedResponse
    {
        /** @var JobOrder|null $jobOrder */
        $jobOrder = $photo->jobOrder()
            ->withoutGlobalScope(OrganizationScope::class)
            ->first();

        if ($jobOrder === null) {
            abort(404);
        }

        $trackingParam = $request->query('tracking');

        if (is_string($trackingParam) && $trackingParam !== '') {
            if (strtoupper(trim($trackingParam)) !== $jobOrder->tracking_code) {
                abort(403);
            }
        } else {
            $user = Auth::user();

            if ($user === null || $user->organization_id !== $jobOrder->organization_id) {
                abort(403);
            }
        }

        $disk = (string) config('filesystems.default', 'local');

        if (! Storage::disk($disk)->exists($photo->storage_path)) {
            abort(404);
        }

        return Storage::disk($disk)->response($photo->storage_path);
    }
}
