<x-mail::message>
# Przypisano Ci zgłoszenie

@if ($assignedBy !== null)
**{{ $assignedBy }}** przypisał(a) Ci zgłoszenie **#{{ $reportId }}** w kategorii **{{ $categoryName }}**.
@else
Przypisano Ci zgłoszenie **#{{ $reportId }}** w kategorii **{{ $categoryName }}**.
@endif

Aktualny status: **{{ $statusLabel }}**.

<x-mail::panel>
{{ $description }}
</x-mail::panel>

<x-mail::button :url="$url">
Zobacz zgłoszenie
</x-mail::button>

Pozdrawiamy,<br>
zespół MENEL
</x-mail::message>
