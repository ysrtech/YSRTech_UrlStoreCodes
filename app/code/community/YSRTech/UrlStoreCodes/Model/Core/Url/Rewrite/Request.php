<?php

/**
 * OpenMage's redirects of URL rewrites ("Create Permanent Redirect for URLs if URL Key
 * Changed", custom redirects) put the internal store code in the URL (/ss_fr/new-key.html),
 * which then needed a second redirect to /fr/new-key.html. Send the store view's real URL.
 */
class YSRTech_UrlStoreCodes_Model_Core_Url_Rewrite_Request extends Mage_Core_Model_Url_Rewrite_Request
{
    protected function _sendRedirectHeaders($url, $isPermanent = false)
    {
        $helper = Mage::helper('ysrtech_urlstorecodes');
        $store = $this->_app->getStore();
        if ($helper->isActive() && !$store->isAdmin()) {
            $prefix = $this->_request->getBaseUrl() . '/' . $store->getCode() . '/';
            if (strpos($url, $prefix) === 0) {
                $url = $store->getBaseUrl(Mage_Core_Model_Store::URL_TYPE_LINK, $this->_request->isSecure())
                    . substr($url, strlen($prefix));
            }
        }
        parent::_sendRedirectHeaders($url, $isPermanent);
    }
}
