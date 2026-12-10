<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <title>Tahsilat Makbuzu {{ $payment->reference_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; color: #162434; font: 10pt/1.42 "DejaVu Sans", Arial, sans-serif; }
        article { border: 1px solid #a6b8c8; border-top: 3px solid #28465e; padding: 6mm 8mm; min-height: 123mm; display: flex; flex-direction: column; }
        p, h1, dl, dd { margin: 0; }
        header { display: flex; justify-content: space-between; gap: 4mm; padding-bottom: 4mm; border-bottom: 1px solid #a6b8c8; }
        .issuer { font-size: 12pt; font-weight: bold; overflow-wrap: anywhere; }
        header > div:first-child { min-width: 0; }
        .subtle, dt { font-size: 8.5pt; color: #475569; }
        h1 { font-size: 16pt; line-height: 1.15; }
        .heading { text-align: right; flex: 0 0 75mm; overflow-wrap: anywhere; }
        .heading p { margin-top: 2mm; }
        .fields { display: grid; grid-template-columns: 1fr 1fr; gap: 2.5mm 6mm; padding: 3mm 0; }
        .span { grid-column: 1 / -1; }
        dd { font-weight: bold; overflow-wrap: anywhere; }
        .description { font-weight: normal; }
        .total { border-top: 1px solid #a6b8c8; border-bottom: 1px solid #a6b8c8; padding: 3mm 0; }
        .total-line { display: flex; justify-content: space-between; align-items: baseline; gap: 4mm; }
        .amount { font-size: 18pt; white-space: nowrap; }
        .words { margin-top: 1mm; }
        .confirmation { margin-top: 3mm; }
        .signature { width: 66mm; margin: auto 0 0 auto; padding-top: 4mm; }
        .signature-line { border-bottom: 1px dotted #789; height: 6mm; }
        footer { margin-top: 4mm; padding-top: 2mm; border-top: 1px solid #d1dbe4; text-align: center; }
    </style>
</head>
<body>
    @php($unit = $payment->account->unit)
    <article aria-label="Tahsilat Makbuzu">
        <header>
            <div>
                <p class="issuer">{{ $apartment->name }}</p>
                <p class="subtle">Apartman Yönetimi</p>
            </div>
            <div class="heading">
                <h1>Tahsilat Makbuzu</h1>
                <p>Makbuz No <strong>{{ $payment->reference_number }}</strong></p>
            </div>
        </header>

        <dl class="fields">
            <div><dt>Hesap Adı</dt><dd>{{ $payment->account->name }}</dd></div>
            <div><dt>Tahsilat Tarihi</dt><dd>{{ $payment->payment_date?->format('d.m.Y') ?? '—' }}</dd></div>
            <div><dt>Daire</dt><dd>{{ $unit ? ($unit->block ? $unit->block.' Blok · ' : '').'Daire '.str_pad($unit->unit_no, 2, '0', STR_PAD_LEFT) : '—' }}</dd></div>
            <div><dt>Ödeme Şekli</dt><dd>{{ $method }}</dd></div>
            <div class="span"><dt>Tahsilat Açıklaması</dt><dd class="description">{{ $payment->description ?: '—' }}</dd></div>
        </dl>

        <div class="total">
            <div class="total-line"><strong>Tahsil Edilen Toplam</strong><strong class="amount">{{ number_format($payment->amount, 2, ',', '.') }} TL</strong></div>
            <p class="words"><span class="subtle">Yazıyla</span> {{ $amountInWords }}</p>
        </div>

        <p class="confirmation">Yukarıda belirtilen tutar apartman yönetimi tarafından tahsil edilmiştir.</p>
        <div class="signature">
            <p><strong>Tahsil Eden</strong></p>
            <p class="subtle signature-line">Ad Soyad</p>
            <p class="subtle signature-line">İmza</p>
        </div>
        <footer class="subtle">AidatCep üzerinden düzenlenmiştir. · aidatcep.com</footer>
    </article>
</body>
</html>
