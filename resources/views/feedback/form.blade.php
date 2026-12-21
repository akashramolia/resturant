<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Feedback · {{ $r->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; margin: 0; color: #0f172a; background: #f8fafc; }
        .card { max-width: 480px; margin: 24px auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 24px; }
        h1 { font-size: 1.3rem; margin: 0 0 4px; color: #1B27C1; }
        .muted { color: #64748b; font-size: .9rem; margin: 0 0 18px; }
        .q { margin: 18px 0 6px; font-weight: 600; }
        .stars { display: flex; flex-direction: row-reverse; justify-content: flex-end; gap: 4px; }
        .stars input { display: none; }
        .stars label { font-size: 2rem; color: #cbd5e1; cursor: pointer; line-height: 1; }
        .stars input:checked ~ label, .stars label:hover, .stars label:hover ~ label { color: #EA8B0F; }
        textarea { width: 100%; min-height: 90px; border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px; font: inherit; }
        button { margin-top: 18px; width: 100%; padding: 12px; border: 0; border-radius: 8px; background: #EA8B0F; color: #fff; font-size: 1rem; font-weight: 600; }
        .err { color: #dc2626; font-size: .9rem; }
        .thanks { text-align: center; font-size: 1.1rem; }
    </style>
</head>
<body>
<div class="card">
    <h1>{{ $r->name }}</h1>
    <p class="muted">Bill {{ $inv->number }} · {{ $inv->invoice_date->format('d M Y') }}</p>

    @if ($fb->submitted_at)
        <p class="thanks">Thank you for your feedback! 🙏</p>
    @else
        <form method="post" action="{{ route('feedback.store', ['token' => $fb->token]) }}">
            @csrf
            @foreach (['overall' => 'How was your visit overall?', 'food' => 'Food', 'service' => 'Service', 'ambience' => 'Ambience'] as $field => $question)
                <div class="q">{{ $question }}@if ($field === 'overall') *@endif</div>
                <div class="stars">
                    @for ($i = 5; $i >= 1; $i--)
                        <input type="radio" id="{{ $field }}{{ $i }}" name="{{ $field }}" value="{{ $i }}" @checked((int) old($field) === $i)>
                        <label for="{{ $field }}{{ $i }}" title="{{ $i }} star{{ $i > 1 ? 's' : '' }}">★</label>
                    @endfor
                </div>
                @error($field)<div class="err">{{ $message }}</div>@enderror
            @endforeach
            <div class="q">Anything you'd like to tell us?</div>
            <textarea name="comment" maxlength="1000">{{ old('comment') }}</textarea>
            <button type="submit">Send feedback</button>
        </form>
    @endif
</div>
</body>
</html>
