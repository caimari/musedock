@php
$__breadcrumbPosition=themeOption('blog.breadcrumb_position','bottom');
if(!in_array($__breadcrumbPosition,['top','bottom','hidden'],true))$__breadcrumbPosition='bottom';
@endphp
@if($__breadcrumbPosition === $breadcrumbSlot)
<div class="md-breadcrumb-{{ $breadcrumbSlot }}">@include('partials.editorial-breadcrumb', $breadcrumbData)</div>
@endif
