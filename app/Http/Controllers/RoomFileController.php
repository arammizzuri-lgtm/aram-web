<?php

namespace App\Http\Controllers;

use App\Models\ProjectMaterial;
use App\Models\RoomChange;
use App\Models\RoomDocument;
use App\Models\RoomDrawing;
use App\Models\RoomMeeting;
use App\Models\RoomPayment;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The files of the client rooms, for the studio: drawings, receipts, change
 * pictures, meeting files, documents, materials. Registered inside the
 * panel's authenticated routes (AdminPanelProvider). The client reaches the
 * same files through their room (RoomController).
 */
class RoomFileController extends Controller
{
    public function drawing(RoomDrawing $drawing): Response
    {
        return $this->file($drawing->file_path, $drawing->downloadName());
    }

    public function change(RoomChange $change): Response
    {
        return $this->file($change->file_path, $change->file_name ?: 'change');
    }

    public function meeting(RoomMeeting $meeting): Response
    {
        return $this->file($meeting->file_path, $meeting->file_name ?: 'meeting');
    }

    public function document(RoomDocument $document): Response
    {
        return $this->file($document->file_path, $document->file_name ?: 'document');
    }

    public function receipt(RoomPayment $payment): Response
    {
        return $this->file($payment->receipt_path, $payment->receipt_name ?: 'receipt');
    }

    /** A material's picture, or its paper. */
    public function material(ProjectMaterial $material, string $file): Response
    {
        return $file === 'image' ? $this->file($material->image_path, 'material') : $this->file($material->file_path, $material->file_name ?: 'material');
    }

    /** They are all on the private disk. */
    private function file(?string $path, string $name): Response
    {
        abort_unless(filled($path) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $name, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
