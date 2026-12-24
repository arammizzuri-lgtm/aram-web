{{-- What waits, said to whoever looks: "your decision" to the client ($text), "Mr. Ali" to anyone else. --}}
<p class="rm-st"><span class="rm-tag rm-tag--now">{{ $v->member ? strtr(bival('room_waiting_for'), ['{name}' => $room->client_name]) : bival($text ?? 'room_waiting') }}</span></p>
