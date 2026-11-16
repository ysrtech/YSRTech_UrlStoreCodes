<?php

/**
 * Store view: URLs carry the store view's URL code (or none) instead of its internal code.
 * Everything else (configuration, cookies, ___store, the API, the admin) keeps the internal code.
 */
class YSRTech_UrlStoreCodes_Model_Core_Store extends Mage_Core_Model_Store
{
    #[Override]
    protected function _updatePathUseStoreView($url)
    {
        if ($this->getStoreInUrl()) {
            $code = Mage::helper('ysrtech_urlstorecodes')->getUrlCode($this);
            if ($code !== '') {
                $url .= $code . '/';
            }
        }
        return $url;
    }
}
