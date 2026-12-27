<?php

namespace App\Auth;

use DateTimeImmutable;
use Laravel\Passport\Bridge\AccessToken as PassportAccessToken;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use League\OAuth2\Server\CryptKeyInterface;
use RuntimeException;
use SensitiveParameter;

/**
 * Adds an issuer and a resource audience (RFC 8707) to Passport's tokens, so a token issued for the REST API
 * cannot be used on the MCP server, or the other way round. Passport keeps the signing key private to its own
 * trait, hence the second copy here.
 */
class AccessToken extends PassportAccessToken
{
    private CryptKeyInterface $signingKey;

    public function setPrivateKey(#[SensitiveParameter] CryptKeyInterface $privateKey): void
    {
        parent::setPrivateKey($privateKey);

        $this->signingKey = $privateKey;
    }

    public function toString(): string
    {
        $contents = $this->signingKey->getKeyContents() ?: throw new RuntimeException('The OAuth private key is empty.');
        $key = InMemory::plainText($contents, $this->signingKey->getPassPhrase() ?? '');
        $configuration = Configuration::forAsymmetricSigner(new Sha256, $key, $key);
        $now = new DateTimeImmutable;

        // EnforceOAuthResource has already checked the parameter. Without one the token is for the REST API.
        $resource = request()->input('resource') ?? Issuer::apiResource();

        return $configuration->builder()
            ->issuedBy(Issuer::url())
            // Passport reads the client id from the first audience.
            ->permittedFor($this->getClient()->getIdentifier(), ...(array) $resource)
            ->identifiedBy($this->getIdentifier())
            ->issuedAt($now)
            ->canOnlyBeUsedAfter($now)
            ->expiresAt($this->getExpiryDateTime())
            ->relatedTo($this->getUserIdentifier() ?? $this->getClient()->getIdentifier())
            ->withClaim('scopes', $this->getScopes())
            ->getToken($configuration->signer(), $configuration->signingKey())
            ->toString();
    }
}
