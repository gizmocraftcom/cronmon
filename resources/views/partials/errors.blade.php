@if (count($errors) > 0)
	<div class="bg-red-50 border border-red-500 text-red-600 rounded p-4 mb-4">
        <ul class="list-none">
    		@foreach ($errors->all() as $error)
    			<li>{{ $error }}</li>
    		@endforeach
        </ul>
	</div>
@endif