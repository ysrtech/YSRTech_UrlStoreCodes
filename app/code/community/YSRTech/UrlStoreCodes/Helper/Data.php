<?php

/**
 * URL store codes: the code a store view shows in URLs, separate from its internal code.
 *
 *  - url_code:          the code in URLs, unique within the website (empty: the internal code)
 *  - url_code_omit:     no code in this store view's URLs (one store view per website)
 *  - former_url_codes:  codes the store view used before; they redirect permanently
 */
class YSRTech_UrlStoreCodes_Helper_Data extends Mage_Core_Helper_Abstract
{
    public const CODE_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,31}$/';

    protected $_moduleName = 'YSRTech_UrlStoreCodes';

    /** @var array website id => maps (per request) */
    protected $_websiteMaps = [];

    /** @var array|null */
    protected $_reserved;

    /**
     * Store codes are in URLs at all ("Add Store Code to Urls").
     */
    public function isActive()
    {
        return Mage::isInstalled() && Mage::getStoreConfigFlag(Mage_Core_Model_Store::XML_PATH_STORE_IN_URL);
    }

    /**
     * The code this store view shows in URLs ('' when it is left out).
     */
    public function getUrlCode(Mage_Core_Model_Store $store)
    {
        if ($store->getData('url_code_omit')) {
            return '';
        }
        $code = trim((string) $store->getData('url_code'));
        return $code !== '' ? $code : (string) $store->getCode();
    }

    /**
     * @return string[]
     */
    public function getFormerUrlCodes(Mage_Core_Model_Store $store)
    {
        return $this->parseCodes($store->getData('former_url_codes'));
    }

    /**
     * "en, EN ,fr" -> ['en', 'fr']
     *
     * @return string[]
     */
    public function parseCodes($value)
    {
        $codes = array_map(fn ($c) => strtolower(trim($c)), explode(',', (string) $value));
        return array_values(array_unique(array_filter($codes, 'strlen')));
    }

    /**
     * Codes of the active store views of a website:
     *  url      => [url code => store]
     *  former   => [former url code => store]
     *  internal => [internal code => store]
     *  omit     => store without a code in its URLs, or null
     *
     * @return array
     */
    public function getWebsiteMap($websiteId)
    {
        $websiteId = (int) $websiteId;
        if (!isset($this->_websiteMaps[$websiteId])) {
            $map = ['url' => [], 'former' => [], 'internal' => [], 'omit' => null];
            foreach (Mage::app()->getStores() as $store) {
                if ((int) $store->getWebsiteId() !== $websiteId || !$store->getIsActive()) {
                    continue;
                }
                $map['internal'][$store->getCode()] = $store;
                $code = $this->getUrlCode($store);
                if ($code === '') {
                    $map['omit'] = $store;
                } else {
                    $map['url'][$code] = $store;
                }
                foreach ($this->getFormerUrlCodes($store) as $former) {
                    $map['former'][$former] = $store;
                }
            }
            $this->_websiteMaps[$websiteId] = $map;
        }
        return $this->_websiteMaps[$websiteId];
    }

    /**
     * Paths served at the root of every domain, without a store code, e.g. robots.txt,
     * sitemap.xml, .well-known/ucp or api/* . Modules list them in config.xml as shell
     * patterns (* also matches "/"): global/ysrtech_urlstorecodes/root_paths/<name>.
     */
    public function isRootPath($path)
    {
        $path = ltrim((string) $path, '/');
        if ($path === '') {
            return false;
        }
        $node = Mage::getConfig()->getNode('global/ysrtech_urlstorecodes/root_paths');
        if (!$node) {
            return false;
        }
        foreach ($node->children() as $pattern) {
            if (fnmatch((string) $pattern, $path)) {
                return true;
            }
        }
        return false;
    }

    public function resetMaps()
    {
        $this->_websiteMaps = [];
    }

    /**
     * Names a URL code may not take: front names of the storefront and the admin, direct
     * access names, and the shop's own directories and scripts.
     *
     * @return string[]
     */
    public function getReservedNames()
    {
        if ($this->_reserved === null) {
            $names = ['media', 'skin', 'js', 'errors', 'downloader', 'var', 'lib', 'app', 'includes', 'shell',
                      'index.php', 'api.php', 'get.php', 'cron.php', 'admin'];
            foreach (['frontend/routers', 'admin/routers'] as $node) {
                $routers = Mage::getConfig()->getNode($node);
                if ($routers) {
                    foreach ($routers->children() as $router) {
                        $frontName = (string) $router->args->frontName;
                        if ($frontName !== '') {
                            $names[] = $frontName;
                        }
                    }
                }
            }
            $custom = (string) Mage::getConfig()->getNode('default/admin/url/custom_path');
            if ($custom !== '') {
                $names[] = $custom;
            }
            $names = array_merge($names, array_keys(Mage::app()->getRequest()->getDirectFrontNames()));
            $this->_reserved = array_values(array_unique(array_map('strtolower', $names)));
        }
        return $this->_reserved;
    }
}
