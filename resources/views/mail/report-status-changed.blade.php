<x-mail::message>
# Zmiana statusu zgłoszenia

Zgłoszenie **#{{ $reportId }}** w kategorii **{{ $categoryName }}** ma nowy status: **{{ $statusLabel }}**.

@if ($reason !== null)
<x-mail::panel>
Powód: {{ $reason }}
</x-mail::panel>
@endif

<x-mail::button :url="$url">
Zobacz zgłoszenie
</x-mail::button>

Otrzymujesz tę wiadomość, ponieważ obserwujesz to zgłoszenie. Możesz przestać je obserwować na stronie zgłoszenia.

Pozdrawiamy,<br>
zespół MENEL
</x-mail::message>
