<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Consultation;
use App\Models\ConsultationAttachment;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Fisa medicala: documente atasate si tiparirea consultatiei. Doar personal, cu acces in jurnal. */
class MedicalController extends Controller
{
    public function attachment(Request $request, ConsultationAttachment $attachment)
    {
        abort_unless($request->user()->can(Permission::CLIENTS_VIEW), 403);
        abort_unless(Storage::disk('private')->exists($attachment->path), 404);
        Audit::log('medical.attachment_viewed', $attachment, 'Document deschis din fișa lui '.$attachment->pet?->name, null, null, $attachment->pet?->user_id);

        return Storage::disk('private')->response($attachment->path, $attachment->original_name ?: basename($attachment->path),
            ['Content-Type' => $attachment->mime ?: 'application/octet-stream', 'Cache-Control' => 'no-store, private']);
    }

    public function print(Request $request, Consultation $consultation)
    {
        abort_unless($request->user()->can(Permission::CLIENTS_VIEW), 403);
        $sections = array_values(array_intersect((array) $request->query('s', array_keys(Consultation::SECTIONS)), array_keys(Consultation::SECTIONS)));
        Audit::log('consultation.printed', $consultation, 'Consultație tipărită', null, null, $consultation->user_id);

        return response()->view('medical.print', [
            'c' => $consultation->load(['pet.owner', 'doctor']),
            'sections' => $sections ?: array_keys(Consultation::SECTIONS),
            'withOwner' => $request->boolean('owner', true),
            'clinic' => ['name' => Settings::get('clinic.legal_name') ?: Settings::get('clinic.name'), 'address' => trim(Settings::get('clinic.address').', '.Settings::get('clinic.city'), ', '), 'phone' => Settings::get('clinic.phone'), 'email' => Settings::get('clinic.email')],
        ])->header('Cache-Control', 'no-store, private');
    }
}
