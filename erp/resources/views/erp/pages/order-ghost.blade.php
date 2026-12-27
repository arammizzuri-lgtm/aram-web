{{-- An item on its way to the server, or one that was refused. --}}
<small x-show="! row.message">Saving…</small><small x-show="row.message" class="erp-wrong" role="alert" x-text="row.message"></small>
<template x-if="row.message"><span class="erp-acts"><button type="button" class="aram-card__link" x-show="row.typed" @click="change(row)">Correct it</button><button type="button" class="aram-card__link" @click="forget(row)">Remove</button></span></template>
