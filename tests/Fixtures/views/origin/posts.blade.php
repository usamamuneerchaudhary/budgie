{{-- A template that compiles to more lines than it has. --}}
<h1>{{ $title }}</h1>

<p>{{ $title }}</p>
@if ($title !== '')
    <p>
        {!! $title !!}
    </p>
@endif

@foreach ($posts as $post)
    <li>
        {{ $post->title }}
        {{ $post->author->name }}
    </li>
@endforeach
