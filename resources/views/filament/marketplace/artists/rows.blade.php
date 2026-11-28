@foreach ($rows as $row)
    <div class="ep-art-row">
        <span>{{ $row[0] }}</span>
        <span @if (($row[2] ?? null) === 'mono') class="ep-art-mono" @endif>{{ $row[1] }}</span>
    </div>
@endforeach
