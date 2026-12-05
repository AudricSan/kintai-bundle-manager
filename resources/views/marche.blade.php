@component('layouts.app', ['titre' => __('bundle-manager::marche.titre')])
    <h1>{{ __('bundle-manager::marche.titre') }}</h1>
    <p>{{ __('bundle-manager::marche.intro') }}</p>

    @if ($statut)
        <p role="status">{{ $statut }}</p>
    @endif

    @if ($erreur)
        <p role="alert">{{ $erreur }}</p>
    @endif

    @if ($bundles === [])
        <p>{{ __('bundle-manager::marche.aucun') }}</p>
    @else
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('bundle-manager::marche.nom') }}</th>
                    <th scope="col">{{ __('bundle-manager::marche.slug') }}</th>
                    <th scope="col">{{ __('bundle-manager::marche.version') }}</th>
                    <th scope="col">{{ __('bundle-manager::marche.installe') }}</th>
                    <th scope="col">{{ __('bundle-manager::marche.actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($bundles as $bundle)
                    <tr>
                        <th scope="row">{{ $bundle['nom'] }}</th>
                        <td>{{ $bundle['slug'] }}</td>
                        <td>{{ $bundle['version'] }}</td>
                        <td>
                            @if (! $bundle['installe'])
                                {{ __('bundle-manager::marche.non') }}
                            @elseif ($bundle['version_installee'] === null)
                                <span class="badge">{{ __('bundle-manager::marche.installe_court') }}</span>
                            @else
                                <span class="badge">{{ __('bundle-manager::marche.installe_version', ['version' => $bundle['version_installee']]) }}</span>
                            @endif
                        </td>
                        <td>
                            <form method="post" action="{{ route('bundle-manager.marche.tester', ['slug' => $bundle['slug']]) }}">
                                @csrf
                                <button class="button" type="submit">{{ __('bundle-manager::marche.tester') }}</button>
                            </form>
                            <form method="post" action="{{ route('bundle-manager.marche.installer', ['slug' => $bundle['slug']]) }}">
                                @csrf
                                <button class="button" type="submit">
                                    {{ $bundle['installe'] && ! $bundle['a_jour'] ? __('bundle-manager::marche.mettre_a_jour') : __('bundle-manager::marche.installer') }}
                                </button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p>{{ __('bundle-manager::marche.rappel') }} <a href="/administration/bundles">{{ __('bundle-manager::marche.lien_bundles') }}</a></p>
@endcomponent
