<?php

namespace Biin2013\LaravelApi\Concretes;

use Biin2013\LaravelApi\Contracts\ResponseInterface;
use Biin2013\LaravelApi\Response\ApiResponse;
use Illuminate\Http\Response;

/**
 * Example alternative renderer: converts the envelope to XML.
 */
class XmlResponse implements ResponseInterface
{
    public function render(ApiResponse $response): Response
    {
        $payload = $response->toArray();

        return new Response(
            $this->buildXml($payload),
            $response->httpStatus,
            array_merge(['Content-Type' => $this->contentType()], $response->headers)
        );
    }

    public function contentType(): string
    {
        return 'application/xml';
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function buildXml(array $data, string $root = 'response'): string
    {
        $xml = '<' . $root . '>';
        foreach ($data as $key => $value) {
            $xml .= $this->buildNode((string) $key, $value);
        }
        return $xml . '</' . $root . '>';
    }

    protected function buildNode(string $key, mixed $value): string
    {
        $key = $this->normalizeKey($key);
        if (is_array($value)) {
            $inner = '';
            $isList = array_is_list($value);
            foreach ($value as $childKey => $child) {
                $inner .= $this->buildNode($isList ? 'item' : (string) $childKey, $child);
            }
            return '<' . $key . '>' . $inner . '</' . $key . '>';
        }

        return '<' . $key . '>' . htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</' . $key . '>';
    }

    protected function normalizeKey(string $key): string
    {
        if ($key === '') {
            return 'item';
        }
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_\-]*$/', $key)) {
            return 'item';
        }
        return $key;
    }
}
