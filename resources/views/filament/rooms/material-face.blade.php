{{-- A material in the admin's list: its picture, else its colour, else how an
     architect draws its kind, as in the client's room. --}}
@once @include('room.icons') @endonce
@php($m = $getRecord())
@if ($m->imageExists())
    <span class="rw-face" style="background-image:url('{{ route('filament.studio-aks-panel.room-material', [$m, 'image']) }}')"></span>
@elseif ($m->hex())
    <span class="rw-face" style="background-color:{{ $m->hex() }}"></span>
@else
    <span class="rw-face"><svg aria-hidden="true"><use href="#m-{{ array_key_exists($m->category, \App\Models\ProjectMaterial::categories()) ? $m->category : 'other' }}"/></svg></span>
@endif
