<?php

namespace Trinos\PostcodeNL\Model;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\GuzzleException;
use Magento\Framework\App\CacheInterface;
use Trinos\PostcodeNL\Api\PostcodeManagementInterface;
use Trinos\PostcodeNL\Model\Config\PostcodeNL as PostcodeNLConfig;

/**
 * Class PostcodeManagement
 * @package Experius\Postcode\Model
 */
class PostcodeManagement implements PostcodeManagementInterface
{
    const API_URL = 'https://api.postcode.eu';

    public function __construct(
        private readonly PostcodeNLConfig $postcodeNLConfig,
        private readonly CacheInterface $cache,
    ) {
    }

    /**
     * @param string $postcode The postcode you would like to get information for.
     * @param string $houseNumber The housenumber you would like to get information for.
     * @param string $houseNumberAddition The housenumber addition you would like to get information for.
     * @return string
     */
    public function getPostcodeInformation(string $postcode, string|int $housenumber, string $housenumberAddition = ''): string
    {
        if (!$this->postcodeNLConfig->isEnabled()) {
            return json_encode(['exception' => (string) __('Postcode check is disabled.')]);
        }

        $cacheKey = $this->getCacheKey($postcode, $housenumber, $housenumberAddition);
        $content = $this->cache->load($cacheKey);
        if ($content) {
            return $content;
        }

        $client = new Client([
            'base_uri' => self::API_URL,
            'timeout' => 3.0,
        ]);

        $apiKey = $this->postcodeNLConfig->getApiKey();
        $apiSecret = $this->postcodeNLConfig->getApiSecret();

        $urlEncPostcode = rawurlencode($postcode);
        $urlEncHousenumber = rawurlencode($housenumber);
        $urlEncHousenumberAdd = rawurlencode($housenumberAddition);

        try {
            $response = $client->request('GET', "/nl/v1/addresses/postcode/$urlEncPostcode/$urlEncHousenumber/$urlEncHousenumberAdd", [
                'auth' => [$apiKey, $apiSecret],
            ]);
        } catch (BadResponseException $e) {
            $response = json_decode($e->getResponse()->getBody()->getContents(), true);
            if (!is_array($response)) {
                $response = [];
            }
            $response['exception'] = isset($response['exception'])
                ? (string)__($response['exception'])
                : $this->getConnectionErrorMessage();
            $content = json_encode($response);
            $this->cache->save($content, $cacheKey, [], 60);

            return $content;
        } catch (GuzzleException $e) {
            return json_encode(['exception' => $this->getConnectionErrorMessage()]);
        }

        $content = $response->getBody()->getContents();
        $this->cache->save($content, $cacheKey, [], 86400);

        return $content;
    }

    private function getConnectionErrorMessage(): string
    {
        return (string)__('Could not connect to the address validation service. Please enter your address manually.');
    }

    private function getCacheKey(string $postcode, string|int $housenumber, string $housenumberAddition = ''): string
    {
        return md5(rawurlencode($postcode) . rawurlencode($housenumber) . rawurlencode($housenumberAddition));
        }
}
