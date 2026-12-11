@if ($dueType === \App\Enums\DueType::Aidat)
    <strong>Varsa kiracıya, yoksa kat malikine</strong> borç yazılır.
@else
    Borç <strong>yalnızca kat malikine</strong> yazılır.
@endif
