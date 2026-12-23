@php
    $sides = [
        'positive' => ['title' => 'Saldos a favor', 'empty' => 'No hay saldos a favor.', 'groups' => $worth['positiveGroups']],
        'negative' => ['title' => 'Deudas y saldos negativos', 'empty' => 'No hay deudas ni saldos negativos.', 'groups' => $worth['negativeGroups']],
    ];
@endphp
<div class="net-worth__columns">
    @foreach($sides as $key => $side)
        <section class="net-worth__panel net-worth__panel--{{ $key }}">
            <h2>{{ $side['title'] }}</h2>
            @forelse($side['groups'] as $group => $label)
                <div class="net-worth__group">
                    <h3 class="net-worth__line"><span>{{ $label }}</span><strong>{{ $money($worth['totals'][$group]) }}</strong></h3>
                    <dl>
                        @foreach($worth['groups'][$group] as $item)
                            <div class="net-worth__line">
                                <dt>
                                    @if ($group === 'advances')
                                        <a class="text-link" href="{{ route('advances.index', $project) }}">{{ $item['name'] }}</a>
                                    @elseif(isset($item['loan_id']))
                                        <a class="text-link" href="{{ route('loans.show', [$project, $item['loan_id']]) }}">{{ $item['name'] }}</a>
                                    @else
                                        {{ $item['name'] }}
                                        @if($item['archived'])<span class="badge badge--muted">Archivada</span>@endif
                                    @endif
                                </dt>
                                <dd>{{ $money($item['amount']) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            @empty
                <p>{{ $worth[$key.'_cents'] === null ? 'Faltan datos de créditos para completar este total.' : $side['empty'] }}</p>
            @endforelse
            <div class="net-worth__line net-worth__subtotal">
                <span>{{ $key === 'positive' ? 'Total que suma' : 'Total que resta' }}</span>
                <strong>{{ $worth[$key.'_cents'] === null ? 'Incompleto' : $money($worth[$key.'_cents']) }}</strong>
            </div>
        </section>
    @endforeach
</div>
