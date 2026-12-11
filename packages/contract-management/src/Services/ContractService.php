<?php

namespace Kapital\ContractManagement\Services;

use App\Models\LegalDocumentVersion;
use App\Support\LegalConsent;
use App\Support\LegalPlaceholders;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Kapital\ContractManagement\Models\Contract;
use Kapital\ContractManagement\Models\ContractVersion;

class ContractService
{
    public function validateContent(Contract $contract, string $content): void
    {
        try {
            // Fixed application fields only: no arbitrary model access or PHP resolvers.
            LegalPlaceholders::html($content, in_array($contract->document_key, LegalConsent::SALE_DOCUMENTS, true) ? null : []);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['body' => $e->getMessage()]);
        }
    }

    public function saveDraft(Contract $contract, array $data): void
    {
        $this->validateContent($contract, $data['body']);
        DB::transaction(function () use ($contract, $data) {
            $locked = $this->lock($contract, (int) $data['revision']);
            $locked->fill([
                'title' => $data['title'], 'body' => $data['body'],
                'change_note' => $data['change_note'] ?? null,
            ]);
            $locked->revision++;
            $locked->save();
        });
    }

    public function publish(Contract $contract, int $revision, string $strategy, int $userId): ContractVersion
    {
        return DB::transaction(function () use ($contract, $revision, $strategy, $userId) {
            $locked = $this->lock($contract, $revision);
            if (blank($locked->body)) {
                throw ValidationException::withMessages(['body' => 'Yayınlamadan önce sözleşme metnini kaydedin.']);
            }
            $this->validateContent($locked, $locked->body);
            $current = LegalDocumentVersion::current($locked->document_key);
            if ($current && $current->body === $locked->body && $current->title === $locked->title) {
                throw ValidationException::withMessages(['body' => 'Taslak, yayındaki sözleşmeyle aynı.']);
            }
            $number = $this->nextVersion($current?->version, $strategy);
            $published = LegalDocumentVersion::publish($locked->document_key, $number, $locked->title, $locked->body);
            // Also works when imported publications carry a future timestamp.
            if ($current && $current->published_at->greaterThan($published->published_at)) {
                throw ValidationException::withMessages(['body' => 'İleri tarihli bir belge sürümü var. Yayın tarihini kontrol edin.']);
            }
            $version = $locked->versions()->create([
                'legal_document_version_id' => $published->id,
                'change_note' => $locked->change_note,
                'created_by' => $userId,
            ]);
            $locked->revision++;
            $locked->save();

            return $version;
        });
    }

    private function lock(Contract $contract, int $revision): Contract
    {
        $locked = Contract::query()->lockForUpdate()->findOrFail($contract->id);
        if ($locked->revision !== $revision) {
            throw ValidationException::withMessages(['revision' => 'Sözleşme başka bir işlemde güncellendi. Sayfayı yenileyip tekrar deneyin.']);
        }

        return $locked;
    }

    private function nextVersion(?string $current, string $strategy): string
    {
        if (! in_array($strategy, ['major', 'minor', 'patch'], true)) {
            throw ValidationException::withMessages(['strategy' => 'Geçersiz sürüm artışı.']);
        }
        if ($current === null) {
            return '1.0.0';
        }
        if (! preg_match('/^(\d+)(?:\.(\d+))?(?:\.(\d+))?$/D', $current, $parts)) {
            throw ValidationException::withMessages(['strategy' => 'Mevcut sürüm numarası otomatik artırılamıyor: '.$current]);
        }
        [$major, $minor, $patch] = [(int) $parts[1], (int) ($parts[2] ?? 0), (int) ($parts[3] ?? 0)];

        return match ($strategy) {
            'major' => ($major + 1).'.0.0',
            'minor' => $major.'.'.($minor + 1).'.0',
            'patch' => $major.'.'.$minor.'.'.($patch + 1),
        };
    }
}
