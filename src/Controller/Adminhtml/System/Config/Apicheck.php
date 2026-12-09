<?php

namespace Trinos\PostcodeNL\Controller\Adminhtml\System\Config;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Store\Model\ScopeInterface;
use Trinos\PostcodeNL\Model\Config\PostcodeNL as PostcodeNLConfig;

class Apicheck extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Trinos_PostcodeNL::config_trinos_postcode';

    const API_URL = 'https://api.postcode.eu';

    public function __construct(
        Context $context,
        private readonly PostcodeNLConfig $postcodeNLConfig,
    ) {
        parent::__construct($context);
    }

    /**
     * Execute action based on request and return result
     *
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        $apiKey = $this->getRequest()->getParam('apikey');
        $apiSecret = (string)$this->getRequest()->getParam('apisecret');

        if (preg_match('/^\*+$/', $apiSecret) === 1) {
            $apiSecret = $this->getStoredApiSecret();
        }

        $result = $this->resultFactory->create(ResultFactory::TYPE_JSON);

        if (empty($apiKey) || empty($apiSecret)) {
            return $result->setData([
                'success' => false,
                'message' => __('Please fill in the API key and secret'),
            ]);
        }

        try {
            $accountInfo = json_decode($this->getAccountInfo($apiKey, $apiSecret), true);
        } catch (ClientException $e) {
            return $result->setData([
                'success' => false,
                'message' => in_array($e->getResponse()->getStatusCode(), [401, 403], true)
                    ? __('The API key and secret are not valid')
                    : __('The API key and secret could not be checked'),
            ]);
        } catch (GuzzleException) {
            return $result->setData([
                'success' => false,
                'message' => __('Could not connect to the Postcode.nl API'),
            ]);
        }

        if (isset($accountInfo['hasAccess']) && !$accountInfo['hasAccess']) {
            return $result->setData([
                'success' => false,
                'message' => __('The API key and secret are valid but you do not have access to the API'),
            ]);
        }

        return $result->setData([
            'success' => true,
            'message' => __('The API key and secret are valid'),
        ]);
    }

    private function getStoredApiSecret(): string
    {
        $storeId = $this->getRequest()->getParam('store');
        if ($storeId !== null && $storeId !== '') {
            return $this->postcodeNLConfig->getApiSecret(ScopeInterface::SCOPE_STORE, (int)$storeId);
        }

        $websiteId = $this->getRequest()->getParam('website');
        if ($websiteId !== null && $websiteId !== '') {
            return $this->postcodeNLConfig->getApiSecret(ScopeInterface::SCOPE_WEBSITE, (int)$websiteId);
        }

        return $this->postcodeNLConfig->getApiSecret(ScopeConfigInterface::SCOPE_TYPE_DEFAULT);
    }

    private function getAccountInfo(string $apiKey, string $apiSecret): string
    {
        $client = new Client([
            'base_uri' => self::API_URL,
            'timeout' => 3.0,
        ]);

        $response = $client->request('GET', '/account/v1/info', [
            'auth' => [$apiKey, $apiSecret],
        ]);

        return $response->getBody()->getContents();
    }
}