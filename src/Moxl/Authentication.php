<?php

namespace Moxl;

use Fabiang\SASL\SASL;

class Authentication
{
    public ?string $username = null;
    public ?string $password = null;
    private $_mechanism;
    private ?string $_type;

    public function choose(array $mechanisms, array $channelBindings = [])
    {
        $choices = [
            'SCRAM-SHA-1',
            'PLAIN',
            // 'ANONYMOUS'
        ];

        foreach ($choices as $choice) {
            if (in_array($choice, $mechanisms)) {
                $this->_type = $choice;

                $this->_mechanism = SASL::fromString($this->_type)->mechanism([
                    'authcid' => $this->username,
                    'secret' => $choice == 'PLAIN'
                        ? $this->password
                        : $this->saslPrep($this->password),
                    'scram' => [
                        'allowed_mechanisms' => $mechanisms,
                        'allowed_channel_bindings' => $channelBindings,
                    ],
                ]);

                break;
            }
        }
    }

    public function getType(): string
    {
        return $this->_type;
    }

    public function getResponse(): string
    {
        return $this->_mechanism->createResponse();
    }

    public function response(): string
    {
        $response = base64_encode($this->getResponse());

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $auth = $dom->createElementNS('urn:ietf:params:xml:ns:xmpp-sasl', 'auth', $response);
        $auth->setAttribute('mechanism', $this->_type);
        $dom->appendChild($auth);

        return $dom->saveXML($dom->documentElement);
    }

    public function challenge($challenge)
    {
        return $this->_mechanism->createResponse($challenge);
    }

    /**
     * @brief Prepare the password with the SASLprep mapping and normalization, required by SCRAM
     * @see https://www.rfc-editor.org/rfc/rfc4013
     */
    private function saslPrep(?string $password): ?string
    {
        if (empty($password)) {
            return $password;
        }

        // Non-ASCII spaces
        $prepared = preg_replace('/[\x{A0}\x{1680}\x{2000}-\x{200B}\x{202F}\x{205F}\x{3000}]/u', ' ', $password);

        // Characters mapped to nothing
        $prepared = preg_replace(
            '/[\x{AD}\x{34F}\x{1806}\x{180B}-\x{180D}\x{200C}\x{200D}\x{2060}\x{FE00}-\x{FE0F}\x{FEFF}]/u',
            '',
            (string) $prepared
        );

        // Not a valid UTF-8 string, nothing to prepare
        if ($prepared === null || $prepared === '') {
            return $password;
        }

        return \Normalizer::normalize($prepared, \Normalizer::FORM_KC) ?: $password;
    }

    public function clear()
    {
        $this->username = $this->password = null;
    }
}
