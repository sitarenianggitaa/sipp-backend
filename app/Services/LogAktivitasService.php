<?php

namespace App\Services;

use App\Models\LogAktivitas;
use App\Models\LogPenghapusan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Service untuk pencatatan dan pengelolaan log aktivitas admin/operator.
 *
 * Menyediakan pembuatan log (termasuk untuk guest/publik), soft delete
 * beserta meta-log, restore dari arsip, dan format log untuk response.
 */

class LogAktivitasService
{
    /**
     * Mencatat log aktivitas; `$user` boleh null untuk event publik/guest
     * (mis. login gagal) yang akan tercatat sebagai role `guest`.
     *
     * @param  User|null  $user
     * @param  string     $action
     * @param  string     $description
     * @param  array|null $data
     * @return LogAktivitas
     */
    public function log(
        ?User $user,
        string $action,
        string $description,
        ?array $data = null
    ): LogAktivitas {
        return LogAktivitas::create([
            'admin_id'    => $user?->id,
            'admin_name'  => $user?->name ?? 'Guest',
            'admin_role'  => $user?->role ?? 'guest',
            'action'      => $action,
            'description' => $description,
            'data'        => $data,
        ]);
    }

    /**
     * Melakukan soft delete log dalam satu transaksi sekaligus mencatat
     * meta-log penghapusan (pelaku, alasan, waktu). Hanya dipakai
     * superadmin dari LogAktivitasController::destroy().
     *
     * @param  LogAktivitas $log
     * @param  User         $superadmin
     * @param  string       $reason
     * @return void
     */
    public function softDelete(LogAktivitas $log, User $superadmin, string $reason): void
    {
        DB::transaction(function () use ($log, $superadmin, $reason) {
            LogPenghapusan::create([
                'log_id'          => $log->id,
                'deleted_by'      => $superadmin->id,
                'deleted_by_name' => $superadmin->name,
                'reason'          => $reason,
                'deleted_at'      => now(),
            ]);

            $log->update([
                'deleted_by'      => $superadmin->id,
                'deletion_reason' => $reason,
            ]);
            $log->delete();
        });
    }

    /**
     * Memulihkan log dari arsip dan mengosongkan informasi penghapusan
     * (`deleted_by` dan `deletion_reason`).
     *
     * @param  LogAktivitas $log
     * @return void
     */
    public function restore(LogAktivitas $log): void
    {
        $log->restore();
        $log->update([
            'deleted_by'      => null,
            'deletion_reason' => null,
        ]);
    }

    /**
     * Memformat log aktivitas menjadi array response, termasuk modul,
     * verb, dan label yang diturunkan dari `action`.
     *
     * @param  LogAktivitas $log
     * @return array
     */
    public function formatLog(LogAktivitas $log): array
    {
        return [
            'id'              => $log->id,
            'admin_id'        => $log->admin_id,
            'admin_name'      => $log->admin_name,
            'admin_role'      => $log->admin_role,
            'action'          => $log->action,
            'modul'           => LogAktivitas::modulDariAction($log->action),
            'verb'            => LogAktivitas::verbDariAction($log->action),
            'action_label'    => LogAktivitas::labelDariAction($log->action),
            'description'     => $log->description,
            'data'            => $log->data,
            'created_at'      => $log->created_at?->toIso8601String(),
            'deleted_at'      => $log->deleted_at?->toIso8601String(),
            'deleted_by'      => $log->deleted_by,
            'deletion_reason' => $log->deletion_reason,
        ];
    }
}