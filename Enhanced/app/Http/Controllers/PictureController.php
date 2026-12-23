<?php

namespace App\Http\Controllers;

use App\Security\ImageInspector;
use App\Security\PictureStore;

/** The upload folder is not in public/. This is the only way to get a picture out of it. */
class PictureController extends Controller
{
    public function show(string $folder, string $name)
    {
        // Recipe pictures are public. Profile pictures are only for logged in users.
        abort_if($folder === 'profiles' && !auth()->check(), 403);

        $path = PictureStore::path($folder, $name);
        $type = $path ? ImageInspector::type($path) : null; // checked again, not taken from the file name
        abort_unless((bool) $type, 404);

        return response()->file($path, [
            'Content-Type' => $type === 'jpg' ? 'image/jpeg' : "image/$type",
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
