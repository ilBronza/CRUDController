@extends('uikittemplate::app')

@section('content')
    <div class="resource-filter-editor uk-padding-small">
        <h1 class="uk-h3">{{ __('crud::resource-filters.filters') }}</h1>
        {!! $form->_render() !!}
    </div>
    <style>
        .resource-filter-editor .ibform-closure-buttons {
            position: sticky;
            bottom: 0;
            z-index: 1;
            display: flow-root;
            padding-block: .75rem;
            background-color: var(--uk-background-default, white);
        }
    </style>
@endsection
