<?php

/**
 * URL store codes: admin fields and validation, and the storefront request:
 *
 *  /<url code>/...           -> served by that store view of the current website
 *  /<former url code>/...    -> 301 to /<url code>/... (or to the bare path for a store
 *                               view without a code)
 *  /<internal code>/...      -> 301 to /<url code>/... when the store view has another URL code
 *  /...  (no code)           -> the website's store view without a code, if it has one;
 *                               else 301 to the website's default store view (GET), as
 *                               served by it otherwise
 *  /<other website's code>/... on a domain bound to a website (MAGE_RUN_CODE): 301 to the
 *                               same path on that website's default store view; such a
 *                               domain only serves its own website. Elsewhere OpenMage
 *                               switches to the other website's store view, as before.
 *
 * The website is the one the request runs for (MAGE_RUN_CODE / MAGE_RUN_TYPE).
 */
class YSRTech_UrlStoreCodes_Model_Observer
{
    // ------------------------------------------------------------------ admin

    /**
     * adminhtml_store_edit_form_prepare_form: fields on the store view form.
     */
    public function addStoreFields(Varien_Event_Observer $observer)
    {
        if (Mage::registry('store_type') !== 'store') {
            return;
        }
        $form = $observer->getEvent()->getBlock()->getForm();
        $fieldset = $form ? $form->getElement('store_fieldset') : null;
        if (!$fieldset) {
            return;
        }
        $helper = Mage::helper('ysrtech_urlstorecodes');
        $store = Mage::registry('store_data');
        $values = $store ? $store->getData() : [];
        $fieldset->addField('store_url_code', 'text', [
            'name'     => 'store[url_code]',
            'label'    => $helper->__('URL Store Code'),
            'value'    => $values['url_code'] ?? '',
            'class'    => 'validate-code',
            'note'     => $helper->__('The code shown in URLs when "Add Store Code to Urls" is on, e.g. <strong>fr</strong> for /fr/... Only needs to be unique within the website. Empty: the store view code above.'),
        ], 'code');
        $fieldset->addField('store_url_code_omit', 'select', [
            'name'     => 'store[url_code_omit]',
            'label'    => $helper->__('Leave Code out of URLs'),
            'value'    => (int) ($values['url_code_omit'] ?? 0),
            'values'   => Mage::getSingleton('adminhtml/system_config_source_yesno')->toOptionArray(),
            'note'     => $helper->__('Yes: this store view\'s URLs have no code (one store view per website), e.g. a website with a single language.'),
        ], 'store_url_code');
        $fieldset->addField('store_former_url_codes', 'text', [
            'name'     => 'store[former_url_codes]',
            'label'    => $helper->__('Former URL Code'),
            'value'    => $values['former_url_codes'] ?? '',
            'note'     => $helper->__('Codes this store view used in URLs before, separated by commas. Their URLs redirect permanently (301) to the same page with the current code.'),
        ], 'store_url_code_omit');
    }

    /**
     * store_save_before: URL codes are well formed and unique within the website.
     */
    public function validateStore(Varien_Event_Observer $observer)
    {
        /** @var Mage_Core_Model_Store $store */
        $store = $observer->getEvent()->getStore();
        if (!$store || (int) $store->getId() === Mage_Core_Model_App::ADMIN_STORE_ID && $store->getCode() === 'admin') {
            return;
        }
        $helper = Mage::helper('ysrtech_urlstorecodes');
        $urlCode = strtolower(trim((string) $store->getData('url_code')));
        $omit = (int) (bool) $store->getData('url_code_omit');
        $former = $helper->parseCodes($store->getData('former_url_codes'));
        $store->setData('url_code', $urlCode !== '' ? $urlCode : null)
            ->setData('url_code_omit', $omit)
            ->setData('former_url_codes', $former ? implode(',', $former) : null);

        $effective = $omit ? '' : ($urlCode !== '' ? $urlCode : (string) $store->getCode());
        $reserved = $helper->getReservedNames();
        foreach (array_merge($urlCode !== '' ? [$urlCode] : [], $former) as $code) {
            if (!preg_match(YSRTech_UrlStoreCodes_Helper_Data::CODE_PATTERN, $code)) {
                Mage::throwException($helper->__('URL code "%s": use lower-case letters, digits, "-" and "_" (up to 32 characters, starting with a letter or digit).', $code));
            }
            if (in_array($code, $reserved, true)) {
                Mage::throwException($helper->__('URL code "%s" is a page or folder name of the shop and cannot be used.', $code));
            }
        }
        if ($effective !== '' && in_array($effective, $former, true)) {
            Mage::throwException($helper->__('"%s" is the current URL code; it cannot also be a former one.', $effective));
        }

        // the other store views of the same website
        $others = Mage::getResourceModel('core/store_collection')->setLoadDefault(false)
            ->addFieldToFilter('website_id', (int) $store->getWebsiteId());
        if ($store->getId()) {
            $others->addFieldToFilter('store_id', ['neq' => (int) $store->getId()]);
        }
        foreach ($others as $other) {
            $otherCode = $helper->getUrlCode($other);
            $otherFormer = $helper->getFormerUrlCodes($other);
            if ($omit && $otherCode === '') {
                Mage::throwException($helper->__('Store view "%s" of this website already leaves its code out of URLs; only one store view per website can.', $other->getName()));
            }
            if ($effective !== '' && ($effective === $otherCode || in_array($effective, $otherFormer, true))) {
                Mage::throwException($helper->__('URL code "%s" is already used by store view "%s" of this website.', $effective, $other->getName()));
            }
            foreach ($former as $code) {
                if ($code === $otherCode || in_array($code, $otherFormer, true)) {
                    Mage::throwException($helper->__('Former URL code "%s" is already used by store view "%s" of this website.', $code, $other->getName()));
                }
            }
        }
        $helper->resetMaps();
    }

    // ------------------------------------------------------------------ storefront

    /**
     * controller_front_init_before: map the URL code of the request to its store view, or
     * redirect former / internal codes. OpenMage parses the (rewritten) request when it
     * dispatches it.
     */
    public function resolveRequest(Varien_Event_Observer $observer)
    {
        $helper = Mage::helper('ysrtech_urlstorecodes');
        if (!$helper->isActive() || Mage::app()->getStore()->isAdmin()) {
            return;
        }
        $front = $observer->getEvent()->getFront();
        $request = $front->getRequest();
        $requestUri = (string) $request->getRequestUri();
        if ($requestUri === '') {
            return;
        }
        $query = '';
        if (($pos = strpos($requestUri, '?')) !== false) {
            $query = substr($requestUri, $pos);
            $requestUri = substr($requestUri, 0, $pos);
        }
        $baseUrl = (string) $request->getBaseUrl();
        if ($baseUrl !== '' && strpos($requestUri, $baseUrl) !== 0) {
            return;
        }
        $pathInfo = '/' . ltrim(substr($requestUri, strlen($baseUrl)), '/');
        [$segment, $rest] = array_pad(explode('/', ltrim($pathInfo, '/'), 2), 2, '');

        if ($helper->isRootPath($pathInfo)) {
            return;   // robots.txt, sitemap.xml...: served at the root, no store code
        }
        if ($segment !== '' && ($request->isDirectAccessFrontendName($segment) || $this->_isAdminFrontName($segment))) {
            return;
        }
        $website = $this->_getRequestWebsite();
        if (!$website) {
            return;
        }
        $map = $helper->getWebsiteMap($website->getId());
        $canRedirect = in_array($request->getMethod(), ['GET', 'HEAD'], true);

        if ($segment !== '' && isset($map['url'][$segment])) {
            $store = $map['url'][$segment];
            if ($store->getCode() !== $segment) {
                $this->_rewrite($request, $baseUrl . '/' . $store->getCode() . '/' . $rest . $query);
            }
            return;
        }
        if ($segment !== '' && isset($map['former'][$segment])) {
            $store = $map['former'][$segment];
            if ($canRedirect) {
                $this->_redirect($store, $request, $rest, $query);
            }
            $this->_rewrite($request, $baseUrl . '/' . $store->getCode() . '/' . $rest . $query);
            return;
        }
        if ($segment !== '' && isset($map['internal'][$segment])) {
            $store = $map['internal'][$segment];
            if ($canRedirect && $helper->getUrlCode($store) !== $segment) {
                $this->_redirect($store, $request, $rest, $query);
            }
            return;   // OpenMage serves internal codes itself
        }
        if ($this->_isInternalCodeElsewhere($segment)) {
            // another website's store view
            $default = $this->_isWebsiteBoundRequest() ? $website->getDefaultStore() : null;
            if ($default && $default->getIsActive() && isset($map['internal'][$default->getCode()])) {
                // a domain bound to its website: this website's default store view, same path
                if ($canRedirect) {
                    $this->_redirect($default, $request, $rest, $query);
                }
                $this->_rewrite($request, $baseUrl . '/' . $default->getCode() . '/' . $rest . $query);
            }
            return;   // otherwise OpenMage switches to that store view, as before
        }
        if ($map['omit']) {
            $this->_rewrite($request, $baseUrl . '/' . $map['omit']->getCode() . $pathInfo . $query);
            return;
        }
        // No code, and every store view of the website has one: the website's default store
        // view (a link or bookmark without a code, or the bare domain). OpenMage would answer
        // 404, or serve the home page a second time at "/".
        $default = $website->getDefaultStore();
        if ($default && $default->getIsActive() && isset($map['internal'][$default->getCode()])) {
            if ($canRedirect) {
                $this->_redirect($default, $request, ltrim($pathInfo, '/'), $query);
            }
            $this->_rewrite($request, $baseUrl . '/' . $default->getCode() . $pathInfo . $query);
        }
    }

    /**
     * Serve the request as if it had been made with the internal store code.
     */
    protected function _rewrite(Mage_Core_Controller_Request_Http $request, $uri)
    {
        $request->setRequestUri($uri);
        // the first parse (unknown code) marked the request as "no route"
        $request->setActionName(null);
        $request->setPathInfo();
    }

    protected function _redirect(Mage_Core_Model_Store $store, Mage_Core_Controller_Request_Http $request, $rest, $query)
    {
        $url = $store->getBaseUrl(Mage_Core_Model_Store::URL_TYPE_LINK, $request->isSecure()) . ltrim($rest, '/') . $query;
        Mage::app()->getFrontController()->getResponse()
            ->setRedirect($url, 301)
            ->setHeader('X-Redirect-By', 'YSRTech_UrlStoreCodes', true)
            ->sendResponse();
        exit;
    }

    /**
     * The website the request runs for: MAGE_RUN_CODE / MAGE_RUN_TYPE, else the current one.
     *
     * @return Mage_Core_Model_Website|null
     */
    protected function _getRequestWebsite()
    {
        $code = (string) ($_SERVER['MAGE_RUN_CODE'] ?? '');
        $type = (string) ($_SERVER['MAGE_RUN_TYPE'] ?? 'store');
        try {
            if ($code !== '') {
                switch ($type) {
                    case 'website':
                        return Mage::app()->getWebsite($code);
                    case 'group':
                        return Mage::app()->getGroup($code)->getWebsite();
                    default:
                        return Mage::app()->getStore($code)->getWebsite();
                }
            }
            return Mage::app()->getStore()->getWebsite();
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * The request runs for a website the web server or index.php set for its domain (MAGE_RUN_CODE),
     * so the domain only serves that website.
     */
    protected function _isWebsiteBoundRequest()
    {
        return (string) ($_SERVER['MAGE_RUN_CODE'] ?? '') !== '';
    }

    /**
     * An internal store code of any store view: OpenMage switches to that store itself.
     */
    protected function _isInternalCodeElsewhere($segment)
    {
        if ($segment === '') {
            return false;
        }
        $stores = Mage::app()->getStores(false, true);
        return isset($stores[$segment]);
    }

    protected function _isAdminFrontName($segment)
    {
        $frontName = (string) Mage::getConfig()->getNode('admin/routers/adminhtml/args/frontName');
        $custom = (string) Mage::getStoreConfig('admin/url/custom_path');
        return $segment === $frontName || ($custom !== '' && $segment === $custom);
    }
}
