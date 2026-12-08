@props([
    'href',
    'subjectName',
    'category',
    'symbol',
    'imageUrl' => null,
    'className' => 'Kelas',
    'semester' => null,
    'teacherName' => 'Guru Pengampu',
    'academicYear' => null,
    'stats' => [],
    'footerLabel' => 'Buka Ruang Kelas',
])

<a href="{{ $href }}"
   {{ $attributes->merge(['class' => 'group flex min-w-0 flex-col overflow-hidden rounded-3xl border border-slate-200 bg-white text-left shadow-sm transition duration-300 hover:-translate-y-1 hover:border-[#BBD7E9] hover:shadow-lg']) }}>
    <div class="relative flex min-h-[160px] flex-col justify-between overflow-hidden bg-[#123B60] p-5 text-white">
        @if($imageUrl)
            <img src="{{ $imageUrl }}" alt="{{ $subjectName }}"
                 class="absolute inset-0 h-full w-full object-cover transition duration-500 group-hover:scale-105">
            <div class="pointer-events-none absolute inset-0 bg-gradient-to-br from-[#081628]/85 via-[#123B60]/60 to-[#123B60]/35"></div>
        @else
            <div class="absolute inset-0 bg-gradient-to-br from-[#123B60] to-[#267BB5]"></div>
        @endif

        <div class="relative z-10 flex items-center justify-between gap-2">
            <span class="max-w-[58%] truncate rounded-lg border border-white/30 bg-white/20 px-2.5 py-1 text-[10px] font-bold text-white backdrop-blur-md">
                {{ $className }}
            </span>
            <span class="rounded-full border border-white/20 bg-white/15 px-2.5 py-1 text-[10px] font-semibold text-white/90 backdrop-blur-md">
                {{ $semester ? 'Semester ' . ucfirst($semester) : 'Semester aktif' }}
            </span>
        </div>

        <div class="relative z-10 mt-6 flex items-end justify-between gap-3">
            <div class="min-w-0">
                <p class="truncate text-[9px] font-extrabold uppercase tracking-[.15em] text-white/80">
                    {{ $category }}
                </p>
                <h3 class="mt-0.5 truncate font-serif text-xl font-bold leading-tight text-white drop-shadow">
                    {{ $subjectName }}
                </h3>
            </div>
            <span class="inline-flex h-8 min-w-11 shrink-0 items-center justify-center rounded-lg border border-white/25 bg-white/20 px-2.5 text-[11px] font-extrabold text-white shadow-sm backdrop-blur-md">
                {{ $symbol }}
            </span>
        </div>
    </div>

    <div class="flex flex-1 flex-col justify-between gap-4 p-5">
        <div class="flex min-w-0 items-center gap-3">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-blue-50 text-xs font-black text-[#123B60]">
                {{ strtoupper(substr(trim($teacherName), 0, 2)) }}
            </div>
            <div class="min-w-0">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">
                    Guru Pengampu
                </p>
                <p class="truncate text-xs font-bold text-slate-800">
                    {{ $teacherName }}
                </p>
            </div>
        </div>

        <div class="grid grid-cols-3 gap-2">
            @foreach($stats as $label => $value)
                <div class="flex min-h-[58px] flex-col items-center justify-center rounded-xl border border-slate-100 bg-slate-50 px-2 py-2 text-center">
                    <strong class="font-serif text-base font-black leading-none text-[#123B60]">{{ $value }}</strong>
                    <span class="mt-1 text-[9px] font-bold uppercase tracking-wider text-slate-400">{{ $label }}</span>
                </div>
            @endforeach
        </div>

        <div class="flex items-center justify-between gap-2 border-t border-slate-100 pt-3 text-xs">
            <span class="truncate text-[11px] font-medium text-slate-400">
                Tahun {{ $academicYear ?: 'ajaran berjalan' }}
            </span>
            <span class="inline-flex shrink-0 items-center gap-1 font-bold text-[#123B60] transition group-hover:text-[#267BB5]">
                <span>{{ $footerLabel }}</span>
                <span class="transition group-hover:translate-x-1">&rarr;</span>
            </span>
        </div>
    </div>
</a>
