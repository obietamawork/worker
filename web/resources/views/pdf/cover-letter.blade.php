<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 2cm 2.5cm; }
        body { margin: 0; padding: 0; }
        body {
            font-family: times, serif;
            font-size: 11pt;
            line-height: 1.2;
            color: #111;
        }
        p { margin: 0 0 0.75em 0; }
        p.justify { text-align: justify; }
        table { border-collapse: collapse; margin: 0 0 0.75em 0; }
        td { padding: 0; vertical-align: top; }
        td.label { white-space: nowrap; padding-right: 0.4em; }
        td.colon { padding-right: 0.4em; }
    </style>
</head>
<body>
@foreach ($blocks as $block)
    @if ($block['type'] === 'table')
        <table>
            @foreach ($block['rows'] as [$label, $value])
                <tr><td class="label">{{ $label }}</td><td class="colon">:</td><td>{{ $value }}</td></tr>
            @endforeach
        </table>
    @elseif ($block['type'] === 'gap')
        <div style="height: {{ $block['lines'] * 1.2 }}em"></div>
    @else
        <p @class(['justify' => count($block['lines']) === 1])>
            @foreach ($block['lines'] as $line)
                {{ $line }}@if (! $loop->last)<br>@endif
            @endforeach
        </p>
    @endif
@endforeach
</body>
</html>
