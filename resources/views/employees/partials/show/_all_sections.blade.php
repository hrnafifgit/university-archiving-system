@include('employees.partials.show._header')
<div class="flex-1 overflow-y-auto no-scrollbar min-h-0 divide-y divide-slate-200">
    @include('employees.partials.show._personal')
    @include('employees.partials.show._qualifications')
    @include('employees.partials.show._career')
    @include('employees.partials.show._evaluations')
    @include('employees.partials.show._decisions')
    @include('employees.partials.show._documents')
    @include('employees.partials.show._change_requests')
</div>
