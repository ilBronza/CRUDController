<div class="uk-flex uk-flex-middle uk-flex-wrap uk-margin-small uk-padding-small uk-background-muted">
    <div uk-lightbox>
        <a class="uk-button uk-button-default uk-button-small uk-margin-small-right"
           href="{{ route('crud.resourceFilters.editAll', ['iframed' => 1]) }}"
           data-type="iframe" aria-haspopup="dialog">
            <i class="fa-solid fa-filter" aria-hidden="true"></i>
            {{ __('crud::resource-filters.filters') }}
            @if($count)
                <span class="uk-badge">{{ $count }}</span>
            @endif
        </a>
    </div>
    @if($count)
        @include('crud::resource-filters.reset', ['iconOnly' => true])
        @foreach($summaries as $criteria)
            @foreach($criteria as $criterion)
                <span class="uk-text-small uk-margin-small-right">{{ $criterion['label'] }} · {{ $criterion['selection'] }}</span>
            @endforeach
        @endforeach
    @endif
</div>
