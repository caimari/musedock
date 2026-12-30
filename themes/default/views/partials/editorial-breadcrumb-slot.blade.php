@php
$__breadcrumbPosition=themeOption('blog.breadcrumb_position','top');
if(!in_array($__breadcrumbPosition,['top','bottom','hidden'],true))$__breadcrumbPosition='top';
@endphp
@if($__breadcrumbPosition === $breadcrumbSlot)
<div class="md-breadcrumb-{{ $breadcrumbSlot }}">@include('partials.editorial-breadcrumb', $breadcrumbData)</div>
@endif
