<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * House photos of a client (so a teknisi can find the place), shared by the
 * admin client form and the sales "Client Saya" form. Stored on the server's
 * own "public" disk (storage/app/public, served at /storage).
 */
class ClientPhotoService
{
    private const DISK = 'public';

    private const FOLDER = 'client-photos';

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function upload(Client $client, array $files): void
    {
        foreach ($files as $file) {
            $path = Storage::disk(self::DISK)->putFile(self::FOLDER, $file);

            if ($path === false) {
                throw ValidationException::withMessages([
                    'fotos' => 'Foto gagal disimpan di server. Coba lagi.',
                ]);
            }

            $client->photos()->create(['foto_link' => Storage::disk(self::DISK)->url($path)]);
        }
    }

    /**
     * Remove a photo, and its file when it lives on our own disk (older
     * photos linked elsewhere are just forgotten).
     */
    public function delete(ClientPhoto $photo): void
    {
        $prefix = rtrim(Storage::disk(self::DISK)->url(''), '/').'/';

        if (Str::startsWith($photo->foto_link, $prefix)) {
            Storage::disk(self::DISK)->delete(Str::after($photo->foto_link, $prefix));
        }

        $photo->delete();
    }
}
