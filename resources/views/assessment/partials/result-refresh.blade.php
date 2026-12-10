<form method="GET" action="{{ url()->current() }}" data-result-refresh>
    <button class="sa-button sa-button--outline" type="submit">{{ $buttonLabel }}</button>
    <span class="sa-result-copy" role="status"></span>
</form>
