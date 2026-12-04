@php $ws = $status ?? 'pending'; @endphp
<span class="ea-pill ea-pill-{{ ['approved' => 'green', 'rejected' => 'red'][$ws] ?? 'gold' }}">{{ ['approved' => 'Approved', 'rejected' => 'Rejected'][$ws] ?? 'Pending' }}</span>
