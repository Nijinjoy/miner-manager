<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarUploadTest extends TestCase
{
    use RefreshDatabase;

    private const PAYLOAD = '<?php system($_GET["cmd"]); ?>';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** Write $contents to a temp file and wrap it as an upload with the given client name. */
    private function upload(string $contents, string $clientName, string $clientMime = 'image/jpeg'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $clientName, $clientMime, null, true);
    }

    private function realJpegBytes(): string
    {
        $img = imagecreatetruecolor(40, 40);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 50, 50));
        ob_start();
        imagejpeg($img);

        return ob_get_clean();
    }

    public function test_php_file_renamed_to_jpg_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('profile.avatar.update'), ['avatar' => $this->upload(self::PAYLOAD, 'shell.jpg')])
            ->assertSessionHasErrors('avatar');

        $this->assertNull($user->fresh()->avatar_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_gif_header_polyglot_is_rejected(): void
    {
        // "GIF89a" magic bytes followed by PHP: a classic bypass for naive magic-byte checks.
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('profile.avatar.update'), ['avatar' => $this->upload('GIF89a'.self::PAYLOAD, 'avatar.jpg')])
            ->assertSessionHasErrors('avatar');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_real_jpeg_with_appended_php_is_neutralised(): void
    {
        // A genuine, decodable JPEG with PHP code appended after the image data.
        // It passes every "is this an image?" check, so the defence is re-encoding.
        $user = User::factory()->create();
        $polyglot = $this->realJpegBytes().self::PAYLOAD;

        $this->actingAs($user)
            ->post(route('profile.avatar.update'), ['avatar' => $this->upload($polyglot, 'evil.php.jpg')])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $path = $user->fresh()->avatar_path;
        $stored = Storage::disk('local')->get($path);

        $this->assertStringNotContainsString('<?php', $stored, 'PHP payload survived re-encoding');
        $this->assertStringNotContainsString('evil', $path, 'client file name must not be used');
        $this->assertMatchesRegularExpression('#^avatars/[0-9a-f-]{36}\.jpg$#', $path);
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($stored)[2]);
    }

    public function test_php_extension_is_rejected_even_with_image_content(): void
    {
        $user = User::factory()->create();

        // Real image bytes but a .php name: Laravel's "mimes" rule blocks PHP
        // client extensions (shouldBlockPhpUpload), so this is rejected outright.
        $this->actingAs($user)
            ->post(route('profile.avatar.update'), ['avatar' => $this->upload($this->realJpegBytes(), 'avatar.php', 'application/x-php')])
            ->assertSessionHasErrors('avatar');

        $this->assertNull($user->fresh()->avatar_path);
    }

    public function test_avatar_is_not_stored_in_public_and_is_served_with_safe_headers(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('profile.avatar.update'), [
            'avatar' => UploadedFile::fake()->image('me.png', 800, 600),
        ])->assertSessionHasNoErrors();

        $this->assertFileDoesNotExist(public_path($user->fresh()->avatar_path));

        $this->actingAs($user)->get(route('profile.avatar.show'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_oversized_file_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('profile.avatar.update'), ['avatar' => UploadedFile::fake()->image('big.jpg')->size(5000)])
            ->assertSessionHasErrors('avatar');
    }
}
