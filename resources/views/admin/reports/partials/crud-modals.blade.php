@include('admin.reports.partials.detail-modal')

@if ($canManageReports ?? false)
    @include('admin.reports.partials.create-modal')
    @include('admin.reports.partials.edit-modal')
    @include('admin.reports.partials.delete-modal')
    @include('admin.reports.partials.clear-all-modal')
@endif
