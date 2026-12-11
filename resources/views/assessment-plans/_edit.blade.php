<form method="POST" action="{{ route('assessment-plans.update', $plan) }}" class="mb-8 space-y-4">
    @csrf
    @method('PUT')
    @include('assessment-plans._form')
</form>
@if ($plan->canReviseDistribution())
    @include('assessment-plans._start-period-picker')
@endif
