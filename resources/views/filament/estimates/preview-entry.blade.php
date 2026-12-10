{{-- Infolist ViewEntry: the client copy of the estimate ($getRecord() is the Estimate). --}}
@include('estimates.embedded', ['estimate' => $getRecord()->loadMissing(['project', 'items', 'decider']), 'internal' => false])
