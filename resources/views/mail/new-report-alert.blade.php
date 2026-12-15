<x-mail::message>
# Nowe zgłoszenie

Mieszkaniec dodał zgłoszenie **#{{ $reportId }}** w kategorii **{{ $categoryName }}**.

<x-mail::panel>
{{ $description }}
</x-mail::panel>

Lokalizacja: {{ number_format($lat, 7, '.', '') }}, {{ number_format($lng, 7, '.', '') }}<br>
Zdjęcia: {{ $photosCount }}

<x-mail::button :url="$url">
Zobacz zgłoszenie
</x-mail::button>

Zgłoszenie czeka na weryfikację w panelu urzędu.

Pozdrawiamy,<br>
zespół MENEL
</x-mail::message>
