<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LegalDocumentVersion;
use App\Support\LegalConsent;
use App\Support\LegalPlaceholders;
use Illuminate\Http\Request;
use Kapital\ContractManagement\Models\Contract;
use Kapital\ContractManagement\Services\ContractService;

class AdminContractController extends Controller
{
    public function index()
    {
        return view('admin.contracts.index', [
            'contracts' => Contract::query()->withCount('versions')->orderBy('id')->get()
                ->reject(fn (Contract $contract) => $contract->document_key === LegalConsent::RESIDENT_DATA),
            'publications' => LegalDocumentVersion::query()->orderByDesc('published_at')->orderByDesc('id')->get()->unique('document_key')->keyBy('document_key'),
        ]);
    }

    public function edit(Contract $contract)
    {
        abort_if($contract->document_key === LegalConsent::RESIDENT_DATA, 404);

        return view('admin.contracts.edit', [
            'contract' => $contract,
            'current' => LegalDocumentVersion::current($contract->document_key),
            'versions' => LegalDocumentVersion::query()->where('document_key', $contract->document_key)->orderByDesc('published_at')->orderByDesc('id')->paginate(15),
            'managementVersions' => $contract->versions()->with('creator')->get()->keyBy('legal_document_version_id'),
            'fields' => in_array($contract->document_key, LegalConsent::SALE_DOCUMENTS, true) ? LegalPlaceholders::PUBLIC_LABELS : [],
        ]);
    }

    public function update(Request $request, Contract $contract, ContractService $service)
    {
        abort_if($contract->document_key === LegalConsent::RESIDENT_DATA, 404);

        $service->saveDraft($contract, $this->validated($request));

        return to_route('admin.contracts.edit', $contract)->with('status', 'Taslak kaydedildi. Yayındaki metin henüz değişmedi.');
    }

    public function preview(Request $request, Contract $contract, ContractService $service)
    {
        abort_if($contract->document_key === LegalConsent::RESIDENT_DATA, 404);

        $data = $this->validated($request);
        $service->validateContent($contract, $data['body']);

        return view('admin.contracts.preview', [
            'contract' => $contract, 'data' => $data,
            'html' => LegalPlaceholders::html($data['body'], null),
        ]);
    }

    public function publish(Request $request, Contract $contract, ContractService $service)
    {
        abort_if($contract->document_key === LegalConsent::RESIDENT_DATA, 404);

        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'strategy' => ['required', 'in:major,minor,patch'],
            'confirm' => ['accepted'],
        ]);
        $service->publish($contract, (int) $data['revision'], $data['strategy'], $request->user()->id);

        return to_route('admin.contracts.edit', $contract)->with('status', 'Yeni sözleşme sürümü yayınlandı.');
    }

    public function show(Contract $contract, LegalDocumentVersion $version)
    {
        abort_if($contract->document_key === LegalConsent::RESIDENT_DATA, 404);

        abort_unless($version->document_key === $contract->document_key, 404);

        return view('admin.contracts.version', compact('contract', 'version'));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:200000'],
            'change_note' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
