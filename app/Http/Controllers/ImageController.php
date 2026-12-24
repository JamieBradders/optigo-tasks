<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreImageRequest;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImageController extends Controller
{
    /**
     * Store an image for the Project's rich text on the private disk, and return the URL it is served from.
     */
    public function store(StoreImageRequest $request, Project $project): JsonResponse
    {
        $path = $request->file('image')->store($project->imagesDirectory(), 'local');

        if ($path === false) {
            throw new RuntimeException('The image could not be saved.');
        }

        return response()->json([
            'url' => route('projects.images.show', [$project, basename($path)], absolute: false),
        ], 201);
    }

    /**
     * Serve one of the Project's images to its Members. Non-Members get a 404, so neither the Project nor the image is revealed.
     *
     * An uploaded image never changes, because each one is stored under a new random name, so browsers may cache it for good. The cache is
     * private, so shared caches never hold a Project's images.
     */
    public function show(Project $project, string $image): StreamedResponse
    {
        Gate::authorize('view', $project);

        $path = $project->imagesDirectory().'/'.$image;

        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, headers: [
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
