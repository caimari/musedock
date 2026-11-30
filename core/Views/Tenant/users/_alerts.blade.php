@foreach(['success','error','warning'] as $kind)
  @php $notice = consume_flash($kind); @endphp
  @if($notice)<div class="alert alert-{{ $kind === 'error' ? 'danger' : $kind }}" role="alert">{{ $notice }}</div>@endif
@endforeach
