{{-- Whoever the studio let in to follow the work posts it here: photos from
     the camera or the phone, a few words, or both. The browser makes the
     photos lighter before it sends them (room.js). --}}
<form class="rm-panel rm-form rm-post" id="post" method="post" action="{{ $v->path('/updates') }}" enctype="multipart/form-data"
      data-post data-max="{{ \App\Http\Controllers\RoomController::MAX_PHOTOS }}" data-out="{{ bival('room_post_left_out') }}">
    @csrf
    <h2 class="rm-h2">{{ bival('room_post') }}</h2>
    <div class="rm-post__picks">
        <label class="rm-post__pick rm-post__pick--cam"><x-rm-i n="progress"/><b>{{ bival('room_post_take') }}</b>
            <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" capture="environment"></label>
        <label class="rm-post__pick"><x-rm-i n="photos"/><b>{{ bival('room_post_photos') }}</b>
            <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple aria-describedby="rmPostHint"></label>
    </div>
    <p class="rm-meta" id="rmPostHint">{{ bival('room_post_hint') }}</p>
    <div class="rm-post__photos"></div>
    <textarea name="note" rows="3" maxlength="2000" dir="auto" placeholder="{{ bival('room_post_ph') }}" aria-label="{{ bival('room_post_ph') }}">{{ old('note') }}</textarea>
    <p class="rm-error" role="alert" @unless ($errors->hasAny(['note', 'photos', 'photos.*'])) hidden @endunless>{{ bival('room_post_error') }}</p>
    <button class="rm-btn" type="submit" data-sending="{{ bival('room_post_sending') }}">{{ bival('room_post_send') }}</button>
</form>
