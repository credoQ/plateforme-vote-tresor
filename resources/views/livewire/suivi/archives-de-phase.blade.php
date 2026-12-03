{{-- Bas de la carte de la phase, sur la fiche de l'édition : archives ZIP de la phase. --}}
<section class="documents-phase" aria-labelledby="documents-phase-{{ $this->phase->id }}" @if ($this->enCours) wire:poll.3s @endif>
    <div class="documents-phase__entete">
        <h3 id="documents-phase-{{ $this->phase->id }}">Documents de la phase</h3>
        @if ($this->proposees !== [])
            <div class="documents-phase__actions">
                <x-menu-documents libelle="Archives ZIP" icone="folder-archive" petit>
                    @foreach ($this->proposees as $type => $libelle)
                        <button type="button" class="menu-deroulant__lien" role="menuitem" wire:click="preparer('{{ $type }}')" wire:loading.attr="disabled" wire:target="preparer" @disabled($this->archives[$type]?->enCours())>
                            <i data-lucide="folder-archive"></i>{{ $libelle }}
                        </button>
                    @endforeach
                    <span class="menu-deroulant__note">Un PDF par scrutin, préparé en arrière-plan</span>
                </x-menu-documents>
            </div>
        @endif
    </div>
    @if ($this->proposees === [])
        <p class="aide">Disponible une fois les scrutins de la phase générés.</p>
    @endif
    @foreach ($this->archives as $type => $archive)
        @if ($archive)
            <div wire:key="archive-{{ $type }}">
                @if ($archive->enCours())
                    <div class="alerte alerte--info"><span class="roue alerte__roue" aria-hidden="true"></span><div><strong>{{ $types[$type] }} :</strong> <span class="chiffres">{{ $archive->fait }} / {{ $archive->total }}</span> document(s) préparé(s). Vous pouvez quitter cette page : l’archive vous attendra dans « Mes exports ».</div></div>
                @elseif ($archive->telechargeable())
                    <div class="alerte alerte--succes"><i data-lucide="circle-check"></i><div><strong>{{ $types[$type] }} :</strong> archive prête, {{ $archive->total }} document(s). Téléchargeable jusqu’au {{ $archive->disponibleJusqua() }}, puis supprimée du serveur.
                        <div class="mt-2"><a href="{{ route('exports.telecharger', $archive) }}" class="btn btn-secondaire btn--sm"><i data-lucide="download"></i>Télécharger l’archive</a></div></div></div>
                @else
                    <div class="alerte alerte--erreur"><i data-lucide="circle-alert"></i><div><strong>{{ $types[$type] }} :</strong> la préparation de l’archive a échoué. Relancez-la ; si l’échec se répète, consultez l’écran « Tâches en échec ».</div></div>
                @endif
            </div>
        @endif
    @endforeach
</section>
