<form method="POST" action="{{ route('boms.activate', $bom) }}" data-confirm="Activate {{ $bom->number() }}? Any other active version of this product becomes inactive.">
    @csrf
    <button class="{{ $buttonClass }}">Activate</button>
</form>
