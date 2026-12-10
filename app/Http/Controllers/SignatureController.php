<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Staff;
use App\Support\Audit;
use App\Support\Roles;
use App\Support\Storage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The doctor's signature image (HR).
 *
 * - A doctor can upload or replace their own signature (PNG or JPG, max 1 MB),
 *   stored privately in `stored_files` and referenced from `staff.signature_url`.
 * - Only the doctor linked to the staff record may upload/replace; the OWNER
 *   (and the doctor) may view it.
 * - Every upload, replacement and view is audited.
 */
class SignatureController extends Controller
{
    public const MAX_SIGNATURE_BYTES = 1024 * 1024;

    /** @var array<string, string> */
    public const SIGNATURE_EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
    ];

    /** POST /staff/{id}/signature — the doctor uploads / replaces their own signature. */
    public function store(Request $request, string $id): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->isDoctor(), 403, 'Only a doctor can upload a signature.');

        $staff = Staff::find($id);
        abort_if($staff === null, 404);

        // Only the doctor linked to this staff record may touch their signature.
        abort_unless((string) $actor->staff_id === (string) $staff->id, 403, 'You can only upload your own signature.');

        if (! $request->hasFile('signature')) {
            return back()->withErrors(['signature' => 'noFile']);
        }

        $file = $request->file('signature');
        $extension = self::signatureExtension((string) $file->getMimeType());

        if ($extension === null) {
            return back()->withErrors(['signature' => 'photoInvalidType']);
        }

        if ($file->getSize() > self::MAX_SIGNATURE_BYTES) {
            return back()->withErrors(['signature' => 'photoTooLarge']);
        }

        $oldUrl = $staff->signature_url;
        $key = 'doctor-signature-'.(string) Str::uuid().'.'.$extension;
        Storage::put($key, (string) file_get_contents($file->getRealPath()));
        $staff->forceFill(['signature_url' => '/uploads/'.$key])->save();

        if ($oldUrl !== null && $oldUrl !== '/uploads/'.$key) {
            $oldKey = Storage::keyFromUrl($oldUrl);
            if ($oldKey !== null) {
                try {
                    Storage::remove($oldKey);
                } catch (\Throwable) {
                    // Best-effort.
                }
            }
        }

        Audit::write(
            'Staff',
            $staff->id,
            $oldUrl === null ? 'DOCTOR_SIGNATURE_UPLOADED' : 'DOCTOR_SIGNATURE_REPLACED',
            $oldUrl === null ? null : ['signatureUrl' => $oldUrl],
            ['signatureUrl' => $staff->signature_url],
            ['id' => $actor->id, 'name' => $actor->name],
        );

        return back()->with('status', __('staff.signatureSaved'));
    }

    /** GET /staff/{id}/signature — serve the signature image (owner or the doctor themselves). */
    public function show(Request $request, string $id): Response
    {
        $actor = $request->user();
        $staff = Staff::find($id);
        abort_if($staff === null, 404);

        $allowed = Roles::isOwner($actor->role)
            || ($actor->isDoctor() && (string) $actor->staff_id === (string) $staff->id);
        abort_unless($allowed, 403);

        $signatureUrl = $staff->signature_url;
        if ($signatureUrl === null) {
            abort(404);
        }

        $key = Storage::keyFromUrl($signatureUrl);
        if ($key === null) {
            abort(404);
        }

        try {
            $data = Storage::get($key);
        } catch (\InvalidArgumentException) {
            abort(404);
        }

        if ($data === null) {
            abort(404);
        }

        Audit::write(
            'Staff',
            $staff->id,
            'DOCTOR_SIGNATURE_VIEWED',
            null,
            null,
            ['id' => $actor->id, 'name' => $actor->name],
        );

        return response($data, 200, [
            'Content-Type' => Storage::detectMime($data),
            'Cache-Control' => 'private, max-age=300',
            'Content-Length' => (string) strlen($data),
        ]);
    }

    private static function signatureExtension(?string $mimeType): ?string
    {
        return self::SIGNATURE_EXTENSIONS[$mimeType] ?? null;
    }
}
