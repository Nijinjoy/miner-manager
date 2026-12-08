<?php

namespace App\Http\Controllers;

use App\Services\AvatarProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class AvatarController extends Controller
{
    public function update(Request $request, AvatarProcessor $processor): RedirectResponse
    {
        $request->validate([
            'avatar' => [
                'required',
                'file',
                'max:2048', // KB
                // "mimes" checks the content-sniffed type, not the client file name.
                'mimes:jpg,jpeg,png,webp',
                // Guards against decompression bombs (huge pixel counts in a tiny file).
                'dimensions:max_width=4000,max_height=4000',
            ],
        ]);

        try {
            $path = $processor->store($request->file('avatar'));
        } catch (RuntimeException) {
            return back()->withErrors(['avatar' => 'The avatar must be a real JPG, PNG or WebP image.']);
        }

        $user = $request->user();
        $old = $user->avatar_path;

        $user->forceFill(['avatar_path' => $path])->save();

        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return redirect()->route('profile.edit')->with('status', 'Avatar updated.');
    }

    public function show(Request $request): Response
    {
        $path = $request->user()->avatar_path;

        abort_if(! $path || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'avatar.jpg', [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
