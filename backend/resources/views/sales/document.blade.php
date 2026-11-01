<!doctype html>
<html lang="{{ $locale }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><style>
body { font-family: dejavusans; font-size: 10pt; color: #203247; }
h1 { color: #173f5f; font-size: 24pt; margin-bottom: 6pt; } h3 { font-size: 12pt; }
table { width: 100%; border-collapse: collapse; margin-top: 18pt; }
th { background: #173f5f; color: white; font-size: 9pt; } td, th { padding: 8pt 5pt; border-bottom: 1px solid #dce3eb; }
.meta { color: #526579; } .totals { width: 55%; margin-left: auto; } .total { background: #eaf1f6; font-weight: bold; }
</style></head>
<body>
@php
$ar = $locale === 'ar';
$german = ['Quotation'=>'Angebot','Sales order'=>'Auftrag','Invoice'=>'Rechnung','DRAFT — not issued'=>'ENTWURF — nicht ausgestellt','Issue date'=>'Ausstellungsdatum','Due / expiry date'=>'Fälligkeits- / Ablaufdatum','From'=>'Von','Tax number'=>'Steuernummer','Customer'=>'Kunde','Description'=>'Beschreibung','Qty'=>'Menge','Price'=>'Preis','Discount %'=>'Rabatt %','Tax %'=>'Steuer %','Total'=>'Gesamt','Subtotal'=>'Zwischensumme','Discount'=>'Rabatt','Tax'=>'Steuer','Paid'=>'Bezahlt','Balance due'=>'Offener Betrag','Notes / terms'=>'Hinweise / Bedingungen'];
$t = fn($en, $arabic) => $ar ? $arabic : ($locale === 'de' ? ($german[$en] ?? $en) : $en);
$format = function($n, $precision) use ($locale) {
    $decimal = \Brick\Math\BigDecimal::of((string) $n)->toScale($precision, \Brick\Math\RoundingMode::HalfUp);
    [$whole, $fraction] = array_pad(explode('.', (string) $decimal), 2, '');
    return preg_replace('/\B(?=(\d{3})+(?!\d))/', $locale === 'de' ? '.' : ',', $whole).($precision ? ($locale === 'de' ? ',' : '.').$fraction : '');
};
$money = fn($n) => $format($n, $data['currency_precision']);
$statusLabels = ['draft'=>'مسودة','sent'=>'مرسل','accepted'=>'مقبول','rejected'=>'مرفوض','confirmed'=>'مؤكد','fulfilled'=>'منفذ','issued'=>'صادرة','partially_paid'=>'مدفوعة جزئياً','paid'=>'مدفوعة','cancelled'=>'ملغى'];
$germanStatus = ['draft'=>'Entwurf','sent'=>'Versendet','accepted'=>'Angenommen','rejected'=>'Abgelehnt','confirmed'=>'Bestätigt','fulfilled'=>'Erfüllt','issued'=>'Ausgestellt','partially_paid'=>'Teilweise bezahlt','paid'=>'Bezahlt','cancelled'=>'Storniert'];
$title = ['quote' => $t('Quotation', 'عرض سعر'), 'order' => $t('Sales order', 'أمر بيع'), 'invoice' => $t('Invoice', 'فاتورة')][$data['kind']];
@endphp
<h1>{{ $title }}</h1>
<p><strong dir="ltr">{{ $data['number'] }}</strong> | {{ $ar ? ($statusLabels[$data['status']] ?? $data['status']) : ($locale === 'de' ? ($germanStatus[$data['status']] ?? $data['status']) : str_replace('_', ' ', $data['status'])) }}</p>
@if ($data['status'] === 'draft')<p style="color:#b45309">{{ $t('DRAFT — not issued', 'مسودة — غير صادرة') }}</p>@endif
<p class="meta">{{ $t('Issue date', 'تاريخ الإصدار') }}: {{ $data['issue_date'] }}
@if($data['due_date']) | {{ $t('Due / expiry date', 'تاريخ الاستحقاق / الصلاحية') }}: {{ $data['due_date'] }} @endif</p>
<table><tr><td width="50%" valign="top">
<h3>{{ $t('From', 'من') }}</h3>
<strong>{{ $data['seller']['legal_name'] ?? $data['seller']['display_name'] ?? '' }}</strong><br>
{{ $data['seller']['address'] ?? '' }}<br>{{ $data['seller']['email'] ?? '' }}<br>
{{ $t('Tax number', 'الرقم الضريبي') }}: {{ $data['seller']['tax_number'] ?? '—' }}
</td><td valign="top">
<h3>{{ $t('Customer', 'العميل') }}</h3><strong>{{ $data['customer']['name'] }}</strong><br>
{{ $data['customer']['company_name'] ?? '' }}<br>{{ $data['customer']['address'] ?? '' }}<br>{{ $data['customer']['email'] ?? '' }}<br>
{{ $t('Tax number', 'الرقم الضريبي') }}: {{ $data['customer']['tax_number'] ?? '—' }}
</td></tr></table>
<table><thead><tr>
<th>{{ $t('Description', 'الوصف') }}</th><th>{{ $t('Qty', 'الكمية') }}</th><th>{{ $t('Price', 'السعر') }}</th><th>{{ $t('Discount %', 'الخصم %') }}</th><th>{{ $t('Tax %', 'الضريبة %') }}</th><th>{{ $t('Total', 'المجموع') }}</th>
</tr></thead><tbody>
@foreach($data['lines'] as $line)<tr>
<td>{{ $line['description'] }} @if(!empty($line['unit'])) ({{ $line['unit'] }}) @endif</td>
<td>{{ $line['quantity'] }}</td><td>{{ $format($line['unit_price'], 4) }}</td><td>{{ $line['discount_percent'] }}</td><td>{{ $line['tax_percent'] }}</td><td>{{ $money($line['total']) }}</td>
</tr>@endforeach
</tbody></table>
<table class="totals">
<tr><td>{{ $t('Subtotal', 'المجموع الفرعي') }}</td><td>{{ $money($data['subtotal']) }}</td></tr>
<tr><td>{{ $t('Discount', 'الخصم') }}</td><td>{{ $money($data['discount_total']) }}</td></tr>
<tr><td>{{ $t('Tax', 'الضريبة') }}</td><td>{{ $money($data['tax_total']) }}</td></tr>
<tr class="total"><td>{{ $t('Total', 'الإجمالي') }} ({{ $data['currency_code'] }})</td><td>{{ $money($data['total']) }}</td></tr>
@if($data['kind'] === 'invoice')
<tr><td>{{ $t('Paid', 'المدفوع') }}</td><td>{{ $money($data['paid_total']) }}</td></tr>
<tr class="total"><td>{{ $t('Balance due', 'المبلغ المتبقي') }}</td><td>{{ $money($data['balance']) }}</td></tr>
@endif
</table>
@if($data['notes'])<h3>{{ $t('Notes / terms', 'ملاحظات / شروط') }}</h3><p style="white-space:pre-wrap">{{ $data['notes'] }}</p>@endif
</body></html>
