<?php

namespace App\Http\Controllers;

use App\Models\Table;
use App\Support\QrCode;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TableQrController extends Controller
{
    /**
     * Printable QR cards (A4): every active table, or one table via ?table={id}.
     * Staff print it or save it as PDF from the browser.
     */
    public function print(Request $request): View
    {
        $tables = Table::query()
            ->when($request->integer('table'), fn ($q, int $id) => $q->whereKey($id), fn ($q) => $q->where('is_active', true))
            ->orderBy('number')
            ->get();

        abort_if($tables->isEmpty(), 404);

        return view('staff.table-qr-print', ['tables' => $tables]);
    }

    public function svg(Table $table): Response
    {
        return response(QrCode::brandedSvg($table->entryUrl(), 600), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="QR_Meja_'.preg_replace('/[^A-Za-z0-9_-]/', '', $table->number).'.svg"',
        ]);
    }
}
