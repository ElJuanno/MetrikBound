@props(['disabled' => false])

<input {{ $disabled ? 'disabled' : '' }} {!! $attributes->merge(['class' => 'border-gray-300 focus:border-slate-300 focus:ring-slate-300 rounded-md']) !!}>
