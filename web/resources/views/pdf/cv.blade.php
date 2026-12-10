<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $kind->label() }} - {{ $doc['name'] }}</title>
    <style>
        @font-face { font-family: 'Source Sans 3'; font-weight: normal; font-style: normal; src: url('{{ $fontDir }}/SourceSans3-Regular.ttf') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: bold; font-style: normal; src: url('{{ $fontDir }}/SourceSans3-Bold.ttf') format('truetype'); }
        @font-face { font-family: 'Source Sans 3 Semibold'; font-weight: normal; font-style: normal; src: url('{{ $fontDir }}/SourceSans3-Semibold.ttf') format('truetype'); }

        @page { margin: 1.4cm 1.5cm; }
        /*
         * dompdf mengalikan line-height dengan tinggi huruf (ascender - descender, dikali
         * font_height_ratio 1.1), bukan dengan ukuran huruf. Untuk Source Sans 3 hasilnya
         * sekitar 1,44 kali ukuran huruf, jadi line-height 0.87 berarti jarak baris sekitar 1,25.
         */
        body {
            margin: 0;
            font-family: 'Source Sans 3', sans-serif;
            font-size: 10pt;
            line-height: 0.87;
            color: #1f2328;
        }
        a { color: inherit; text-decoration: none; }
        table { border-collapse: collapse; width: 100%; }
        td { padding: 0; vertical-align: top; }

        .name { font-size: 24pt; font-weight: bold; color: #1e2a4a; line-height: 0.76; }
        .title { font-family: 'Source Sans 3 Semibold', sans-serif; font-size: 12pt; color: #1e2a4a; margin-top: 3pt; }
        .contacts { font-size: 9.5pt; color: #555; margin-top: 7pt; }
        .sep { color: #b0b0b0; }
        td.photo { width: 3cm; text-align: right; }
        td.photo img { width: 3cm; height: 4cm; }

        h2 {
            font-size: 11pt;
            font-weight: bold;
            color: #1e2a4a;
            text-transform: uppercase;
            letter-spacing: 0.8pt;
            border-bottom: 1.2pt solid #1e2a4a;
            padding-bottom: 2pt;
            margin: 9pt 0 4pt 0;
            page-break-after: avoid;
        }
        /* Judul entri dan subjudulnya selalu ikut pindah halaman bersama baris pertama isinya. */
        table.entry { margin-top: 4pt; page-break-inside: avoid; page-break-after: avoid; }
        table.entry td.t { font-weight: bold; }
        table.entry td.d { text-align: right; white-space: nowrap; color: #555; padding-left: 10pt; width: 1%; }
        .subtitle { color: #555; page-break-after: avoid; }
        p { margin: 2pt 0; }
        ul { margin: 2pt 0; padding-left: 13pt; }
        li { margin: 0 0 0.5pt 0; }
    </style>
</head>
<body>
<table class="head">
    <tr>
        <td>
            <div class="name">{{ $doc['name'] }}</div>
            <div class="title">{{ $doc['title'] }}</div>
            <div class="contacts">
                @foreach ($doc['contacts'] as $line)
                    @foreach ($line as $item){{ \App\Cv\CvText::contact($item) }}@if (! $loop->last)<span class="sep"> &nbsp;|&nbsp; </span>@endif @endforeach
                    @if (! $loop->last)<br>@endif
                @endforeach
            </div>
        </td>
        @if ($photo !== null)
            <td class="photo"><img src="{{ $photo }}" alt=""></td>
        @endif
    </tr>
</table>

@foreach ($doc['sections'] as $section)
    <h2>{{ $section['title'] }}</h2>
    @foreach ($section['blocks'] as $block)
        @if ($block['type'] === 'entry')
            <table class="entry">
                <tr>
                    <td class="t">{{ $block['title'] }}</td>
                    @if ($block['date'] !== null)
                        <td class="d">{{ $block['date'] }}</td>
                    @endif
                </tr>
            </table>
            @if ($block['subtitle'] !== null)
                <div class="subtitle">{{ \App\Cv\CvText::html($block['subtitle']) }}</div>
            @endif
        @elseif ($block['type'] === 'paragraph')
            <p>
                @foreach ($block['lines'] as $line)
                    {{ \App\Cv\CvText::html($line) }}@if (! $loop->last)<br>@endif
                @endforeach
            </p>
        @else
            <ul>
                @foreach ($block['items'] as $item)
                    <li>{{ \App\Cv\CvText::html($item) }}</li>
                @endforeach
            </ul>
        @endif
    @endforeach
@endforeach
</body>
</html>
