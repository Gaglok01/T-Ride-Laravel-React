<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Wait Rules · T-Ride Admin</title>
  <style>
    body { background:#f7f6f2; color:#24231f; font:16px/1.5 system-ui,sans-serif; margin:0; }
    main { max-width:38rem; margin:3rem auto; padding:0 1rem; }
    h1 { margin-bottom:.3rem; }
    form { background:white; border:1px solid #e2dfd6; border-radius:16px; padding:1.4rem; }
    label { display:block; font-weight:650; margin-top:1rem; }
    input { display:block; box-sizing:border-box; width:100%; padding:.65rem; border:1px solid #aca79b; border-radius:8px; font:inherit; }
    small { display:block; margin-top:.3rem; color:#5c584e; }
    button { margin-top:1.4rem; padding:.7rem 1.1rem; background:#f2ca6c; color:#24231f; border:0; border-radius:8px; font:inherit; font-weight:700; cursor:pointer; }
    .errors { color:#9b2226; }
  </style>
</head>
<body>
<main>
  <a href="{{ route('admin.pricing-rules') }}">Back to Pricing Rules</a>
  <h1>Wait Rules</h1>
  <p>Configure the free pickup period, the billable waiting limit and the rate per minute.</p>
  @if (session('status'))
    <p role="status">{{ session('status') }}</p>
  @endif
  @if ($errors->any())
    <ul class="errors" role="alert">
      @foreach ($errors->all() as $error)
        <li>{{ $error }}</li>
      @endforeach
    </ul>
  @endif
  <form method="post" action="{{ route('admin.wait-rules.update') }}">
    @csrf
    <label for="free_minutes">Free waiting minutes</label>
    <input id="free_minutes" name="free_minutes" type="number" min="0" max="60" required
      value="{{ old('free_minutes', $rules->free_minutes) }}">
    <label for="max_billable_minutes">Maximum billable minutes before extension</label>
    <input id="max_billable_minutes" name="max_billable_minutes" type="number" min="1" max="120" required
      value="{{ old('max_billable_minutes', $rules->max_billable_minutes) }}">
    <small>This limit starts after the free waiting period.</small>
    <label for="rate_dollars">Waiting rate per minute (USD)</label>
    <input id="rate_dollars" name="rate_dollars" type="number" min="0" max="99.99" step="0.01" required
      value="{{ old('rate_dollars', sprintf('%d.%02d', intdiv($rules->rate_cents_per_minute, 100), $rules->rate_cents_per_minute % 100)) }}">
    <button type="submit">Save wait rules</button>
  </form>
</main>
</body>
</html>
