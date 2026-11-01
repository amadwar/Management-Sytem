<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Sales\SalesWorkflow;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SalesDocumentRequest;
use App\Http\Resources\Api\V1\SalesDocumentResource;
use App\Models\SalesDocument;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

final class SalesDocumentController extends Controller
{
    public function index(Request $request)
    {
        $query = SalesDocument::query()->with('payments')->latest('id');
        if ($kind = $request->query('kind')) {
            $query->where('kind', $kind);
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($search = trim((string) $request->query('search'))) {
            $query->where('number', 'like', '%'.$search.'%');
        }

        return SalesDocumentResource::collection($query->paginate(max(1, min((int) $request->query('per_page', 20), 100))));
    }

    public function show(string $document)
    {
        return $this->resource($this->find($document));
    }

    public function store(SalesDocumentRequest $request, SalesWorkflow $workflow)
    {
        return $this->resource($workflow->save($request->validated(), $request));
    }

    public function update(SalesDocumentRequest $request, string $document, SalesWorkflow $workflow)
    {
        return $this->resource($workflow->save($request->validated(), $request, $document));
    }

    public function transition(Request $request, string $document, SalesWorkflow $workflow)
    {
        $data = $request->validate(['status' => ['required', 'string', 'max:30'], 'version' => ['required', 'integer', 'min:1']]);

        return $this->resource($workflow->transition($document, $data, $request));
    }

    public function convert(Request $request, string $document, SalesWorkflow $workflow)
    {
        return $this->resource($workflow->convert($document, $request));
    }

    public function pay(Request $request, string $document, SalesWorkflow $workflow)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:99999999999999'],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'method' => ['required', Rule::in(['cash', 'bank_transfer', 'card', 'other'])],
            'reference' => ['nullable', 'string', 'max:255'], 'idempotency_key' => ['required', 'uuid'],
        ]);

        return $this->resource($workflow->pay($document, $data, $request));
    }

    public function voidPayment(Request $request, string $document, string $payment, SalesWorkflow $workflow)
    {
        $data = $request->validate(['void_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'reason' => ['required', 'string', 'max:500']]);

        return $this->resource($workflow->voidPayment($document, $payment, $data, $request));
    }

    public function pdf(Request $request, string $document)
    {
        $doc = $this->find($document);
        $data = $this->resource($doc)->resolve($request);
        $request->validate(['locale' => ['sometimes', Rule::in(['ar', 'en', 'de'])]]);
        $locale = $request->query('locale', 'en');
        $pdf = new Mpdf(['tempDir' => storage_path('app/mpdf'), 'mode' => 'utf-8', 'format' => 'A4', 'default_font' => 'dejavusans', 'margin_top' => 16, 'margin_bottom' => 18]);
        $pdf->autoScriptToLang = true;
        $pdf->autoLangToFont = true;
        $pdf->SetTitle($doc->number);
        $pdf->SetHTMLFooter('<div style="text-align:center;font-size:9px">'.$doc->number.' | {PAGENO} / {nbpg}</div>');
        $pdf->WriteHTML(view('sales.document', compact('data', 'locale'))->render());

        return response($pdf->Output('', Destination::STRING_RETURN), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$doc->number.'.pdf"', 'Cache-Control' => 'private, no-store',
        ]);
    }

    private function find(string $id): SalesDocument
    {
        return SalesDocument::query()->where('public_id', $id)->firstOrFail();
    }

    private function resource(SalesDocument $doc): SalesDocumentResource
    {
        return new SalesDocumentResource($doc->load(['payments', 'events']));
    }
}
