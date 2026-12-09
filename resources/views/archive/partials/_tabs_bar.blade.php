@php
    $canCreateArchiveTab = \App\Models\AppUser::canCurrent('archive.create');
@endphp

@if($activeArchiveTab === 'index')
    @section('subnav_actions')
        <div class="flex flex-wrap items-center gap-1.5 text-xs">
            @if($canCreateArchiveTab)
                <button type="button"
                        onclick="openModal('directUploadModal')"
                        title="أرشفة وثيقة"
                        aria-label="أرشفة وثيقة"
                        class="px-2.5 py-1.5 rounded-lg bg-primary hover:bg-primary-dark text-white font-bold transition inline-flex flex-col items-center justify-center gap-0.5 shadow-2xs cursor-pointer shrink-0 min-w-[48px]">
                    <i class="fa-solid fa-cloud-arrow-up text-sm"></i>
                    <span class="text-[11px] leading-tight">أرشفة</span>
                </button>
            @endif
        </div>
    @endsection
@endif
