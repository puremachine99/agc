<?php

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Controller;
use App\Http\Requests\Network\StoreNodePhotoRequest;
use App\Models\Odc;
use App\Models\Odp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The location photo of an ODC/ODP box. Uploaded separately from the node's
 * own form (which is sent as JSON), right after the node is saved. Stored on
 * the server's own "public" disk (storage/app/public, served at /storage).
 */
class NodePhotoController extends Controller
{
    private const DISK = 'public';

    public function storeOdc(StoreNodePhotoRequest $request, Odc $odc): JsonResponse
    {
        return $this->store($request, $odc, 'odc-photos');
    }

    public function destroyOdc(Request $request, Odc $odc): JsonResponse
    {
        return $this->destroy($request, $odc);
    }

    public function storeOdp(StoreNodePhotoRequest $request, Odp $odp): JsonResponse
    {
        return $this->store($request, $odp, 'odp-photos');
    }

    public function destroyOdp(Request $request, Odp $odp): JsonResponse
    {
        return $this->destroy($request, $odp);
    }

    private function store(StoreNodePhotoRequest $request, Odc|Odp $node, string $folder): JsonResponse
    {
        $path = Storage::disk(self::DISK)->putFile($folder, $request->file('foto'));

        if ($path === false) {
            throw ValidationException::withMessages([
                'foto' => 'Foto gagal disimpan di server. Coba lagi.',
            ]);
        }

        $this->deleteStoredPhoto($node->foto_link);

        $node->update([
            'foto_link' => Storage::disk(self::DISK)->url($path),
            'updated_by' => $request->user()->id,
        ]);

        return response()->json(['success' => true, 'foto_link' => $node->foto_link]);
    }

    private function destroy(Request $request, Odc|Odp $node): JsonResponse
    {
        $this->deleteStoredPhoto($node->foto_link);

        $node->update(['foto_link' => null, 'updated_by' => $request->user()->id]);

        return response()->json(['success' => true]);
    }

    /**
     * Remove the file behind a previous photo link, when it lives on our own
     * disk; links elsewhere are just forgotten.
     */
    private function deleteStoredPhoto(?string $link): void
    {
        $prefix = rtrim(Storage::disk(self::DISK)->url(''), '/').'/';

        if ($link !== null && Str::startsWith($link, $prefix)) {
            Storage::disk(self::DISK)->delete(Str::after($link, $prefix));
        }
    }
}
