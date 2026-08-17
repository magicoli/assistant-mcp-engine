<?php

namespace Magicoli\AssistantMcpEngine\Filament\Public\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Laravel\Passport\Bridge\Client;
use Laravel\Passport\Bridge\Scope;
use Laravel\Passport\Bridge\User;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use League\OAuth2\Server\RequestTypes\AuthorizationRequest;

/**
 * Passport's own consent screen — App\Providers\AppServiceProvider wires
 * Passport::authorizationView() to redirect here instead of rendering a view directly, so this
 * page gets a real panel's chrome (logo, language switcher, locale) for free. See DEVELOPERS.md
 * for why a hand-assembled Blade view can never reproduce that, only the bare layout shell.
 *
 * AuthorizationController::authorize() (vendor) already put authToken and a serialized
 * AuthorizationRequest in the session before redirecting; mount() only reads that back — the
 * same restricted unserialize() Passport's own RetrievesAuthRequestFromSession trait uses for
 * the approve/deny routes below. A non-destructive peek (session(), never ->pull()): those
 * routes still need the real session entry once the chosen form submits.
 */
class OAuthConsent extends Page
{
    protected static ?string $slug = 'oauth/consent';

    protected static bool $shouldRegisterNavigation = false;

    // Page (unlike SimplePage) renders the full dashboard chrome by default — these three
    // reproduce SimplePage's own centered-card look instead, which is what an auth-adjacent
    // screen like this needs. Can't extend SimplePage directly: Panel::discoverPages() only
    // discovers subclasses of Page, and SimplePage is a sibling of Page, not a child of it —
    // confirmed by tracing discoverComponents()'s own is_subclass_of() check.
    protected string $view = 'filament-panels::pages.simple';

    protected static string $layout = 'filament-panels::components.layout.simple';

    public function hasLogo(): bool
    {
        return true;
    }

    public ?string $clientName = null;

    public ?string $clientId = null;

    public ?string $authToken = null;

    public ?string $state = null;

    /** @var array<int, array{id: string, description: string}> */
    public array $scopes = [];

    public function mount(): void
    {
        $authToken = session('authToken');
        $serializedRequest = session('authRequest');

        if (blank($authToken) || blank($serializedRequest)) {
            $this->redirect('/');

            return;
        }

        $authRequest = unserialize($serializedRequest, ['allowed_classes' => [
            AuthorizationRequest::class,
            Client::class,
            Scope::class,
            User::class,
        ]]);

        $client = app(ClientRepository::class)->find($authRequest->getClient()->getIdentifier());

        $this->clientName = $client->name;
        $this->clientId = $client->id;
        $this->authToken = $authToken;
        $this->state = $authRequest->getState();
        $this->scopes = collect(Passport::scopesFor(
            collect($authRequest->getScopes())
                ->map(fn ($scope) => $scope->getIdentifier())
                ->unique()
                ->all()
        ))->map->toArray()->all();
    }

    public function getHeading(): string
    {
        return filled($this->clientName)
            ? __('oauth.authorize.heading', ['client' => $this->clientName])
            : '';
    }

    public function getSubheading(): string
    {
        return filled($this->clientName)
            ? __('oauth.authorize.signed_in_as', ['name' => auth()->user()->name])
            : '';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Html::make(fn (): string => filled($this->clientName)
                ? view('filament.public.pages.oauth-consent', [
                    'clientName' => $this->clientName,
                    'clientId' => $this->clientId,
                    'authToken' => $this->authToken,
                    'state' => $this->state,
                    'scopes' => $this->scopes,
                ])->render()
                : ''),
        ]);
    }
}
