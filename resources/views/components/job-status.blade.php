@props(['awol' => false, 'silenced' => false])

{{-- Job health badge: OK / Missing (alerting) / Silenced (missing, alerts off). --}}
@if (! $awol)
    <span {{ $attributes->class('inline-flex items-center gap-1.5 whitespace-nowrap rounded-full bg-green-50 px-2.5 py-0.5 text-sm font-semibold text-green-800') }}
          title="Checked in on time">
        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
        OK
    </span>
@elseif ($silenced)
    <span {{ $attributes->class('inline-flex items-center gap-1.5 whitespace-nowrap rounded-full bg-gray-100 px-2.5 py-0.5 text-sm font-semibold text-gray-600') }}
          title="Missed its check-in, but alerts are silenced for this job">
        <i class="fa-solid fa-bell-slash" aria-hidden="true"></i>
        Silenced
    </span>
@else
    <span {{ $attributes->class('inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border border-red-300 bg-red-50 px-2.5 py-0.5 text-sm font-semibold text-red-800') }}
          title="Missed its check-in, alerts are being sent">
        <i class="fa-solid fa-triangle-exclamation motion-safe:animate-pulse" aria-hidden="true"></i>
        Missing
    </span>
@endif
