<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PortalAplikasi;
use Illuminate\Http\JsonResponse;

/**
 * Controller untuk portal aplikasi publik (tanpa autentikasi).
 *
 * Menyediakan daftar aplikasi portal berstatus aktif yang dapat
 * ditampilkan pada halaman publik.
 */

class PortalPublikController extends Controller
{
    /**
     * GET /api/public/portal
     *
     * Menampilkan daftar aplikasi portal aktif dengan field ringkas
     * (id, nama, logo, deskripsi singkat, URL, dan urutan).
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        $items = PortalAplikasi::aktif()->get(['id', 'nama', 'logo', 'deskripsi_singkat', 'url', 'urutan']);

        return response()->json([
            'data' => $items->map(fn ($p) => [
                'id' => $p->id,
                'nama' => $p->nama,
                'logo' => $p->logo ? asset('storage/' . $p->logo) : null,
                'deskripsi_singkat' => $p->deskripsi_singkat,
                'url' => $p->url,
                'urutan' => $p->urutan,
            ]),
        ]);
    }
}