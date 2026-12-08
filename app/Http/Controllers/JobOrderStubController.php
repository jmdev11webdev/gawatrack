<?php

namespace App\Http\Controllers;

use App\Models\JobOrder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

class JobOrderStubController extends Controller
{
    public function __invoke(JobOrder $jobOrder): View
    {
        Gate::authorize('view', $jobOrder);

        $jobOrder->load(['organization', 'branch']);

        $trackUrl = route('track.show', $jobOrder->tracking_code);

        $renderer = new ImageRenderer(
            new RendererStyle(160, 1),
            new SvgImageBackEnd,
        );
        $writer = new Writer($renderer);
        $qrSvg = (string) preg_replace('/^<\?xml[^>]*>\s*/', '', $writer->writeString($trackUrl));

        return view('pages.job-orders.stub', [
            'jobOrder' => $jobOrder,
            'trackUrl' => $trackUrl,
            'qrSvg' => $qrSvg,
        ]);
    }
}
