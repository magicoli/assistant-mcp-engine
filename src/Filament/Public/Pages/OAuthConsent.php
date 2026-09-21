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
 * Passport's consent screen: AppServiceProvider wires Passport::authorizationView() to redirect here,
 * so the page gets a real panel's chrome (see DEVELOPERS.md). mount() only reads back the authToken
 * and the serialized AuthorizationRequest that AuthorizationController::authorize() stored in the
 * session, with the restricted unserialize() Passport's RetrievesAuthRequestFromSession uses. It peeks
 * with session() rather than ->pull(), since the approve and deny routes still need the entry.
 */
class OAuthConsent extends Page
{
    protected static ?string $slug = 'oauth/consent';

    protected static bool $shouldRegisterNavigation = false;

    // Page renders the full dashboard chrome; these three reproduce SimplePage's centered card.
    // SimplePage cannot be extended: Panel::discoverPages() only discovers subclasses of Page.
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
