@php
    $code = $exception->getStatusCode();
    $texts = Lang::has("errors.{$code}_title") ? $code : '500';
@endphp
<x-layouts.error :code="$code" :title="__('errors.'.$texts.'_title')" :text="__('errors.'.$texts.'_text')" />
