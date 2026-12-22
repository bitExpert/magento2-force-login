<?php

/*
 * This file is part of the Force Login module for Magento2.
 *
 * (c) bitExpert AG
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace BitExpert\ForceCustomerLogin\Controller;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;

/**
 * Class HyvaCmsLiveviewHelper
 *
 * Lets the Hyvä CMS Liveview editor work on a store behind the login wall: the editor runs in an iframe
 * without a customer session.
 *
 * @package BitExpert\ForceCustomerLogin\Controller
 */
class HyvaCmsLiveviewHelper
{
    const MODULE_NAME = 'Hyva_CmsLiveviewEditor';
    const PREVIEW_VALIDATOR = 'Hyva\CmsLiveviewEditor\Model\Security\IsValidPreview';
    const PREVIEW_PARAM = 'liveview_preview';
    /*
     * Editor endpoints, with optional index.php and store code. Each endpoint validates the preview token itself.
     * Anchored on purpose: the standard router reads extra path segments as parameters, so an unanchored rule
     * would let guests append /liveview-editor/ to any route.
     */
    const EDITOR_URL_SCHEME = '^(?:/index\.php)?/(?:[a-z][a-z0-9_]*/)?liveview-editor/';

    /**
     * @var ModuleManager
     */
    private $moduleManager;
    /**
     * @var ObjectManagerInterface
     */
    private $objectManager;

    /**
     * Hyvä CMS is an optional dependency: its preview validator is not injected, since setup:di:compile fails on
     * a constructor argument whose class is not installed. It is only fetched once the module is known to be enabled.
     *
     * @param ModuleManager $moduleManager
     * @param ObjectManagerInterface $objectManager
     */
    public function __construct(ModuleManager $moduleManager, ObjectManagerInterface $objectManager)
    {
        $this->moduleManager = $moduleManager;
        $this->objectManager = $objectManager;
    }

    /**
     * Checks whether the request is a Liveview editor call or a page preview with a valid preview token.
     *
     * Known limitation: the preview token is bound to the previewed entity, not to the path, so a valid preview
     * query string also opens other pages for as long as the token is valid.
     *
     * @param string $path
     * @param RequestInterface $request
     * @return bool
     */
    public function isLiveviewRequest($path, RequestInterface $request)
    {
        if (preg_match(sprintf('#%s#i', self::EDITOR_URL_SCHEME), $path) === 1) {
            return $this->isHyvaCmsEnabled();
        }

        // all preview parameters are in the query string
        if (!$request instanceof Http || !$this->hasPreviewToken($request)) {
            return false;
        }

        return $this->isHyvaCmsEnabled() && $this->isValidPreview($request);
    }

    /**
     * @return bool
     */
    private function isHyvaCmsEnabled()
    {
        return $this->moduleManager->isEnabled(self::MODULE_NAME);
    }

    /**
     * @param Http $request
     * @return bool
     */
    private function hasPreviewToken(Http $request)
    {
        if (!$request->isGet()) {
            return false;
        }

        // `?liveview_preview[]=x` gives an array
        $token = $request->getQuery(self::PREVIEW_PARAM, '');
        return is_string($token) && $token !== '';
    }

    /**
     * @param Http $request
     * @return bool
     */
    private function isValidPreview(Http $request)
    {
        $params = [];
        foreach ([self::PREVIEW_PARAM, 'type', 'id', 'version_id', 'scheduled_item'] as $key) {
            $value = $request->getQuery($key, '');
            if (!is_scalar($value)) {
                return false;
            }
            $params[] = (string)$value;
        }

        try {
            return (bool)$this->objectManager->get(self::PREVIEW_VALIDATOR)->execute(...$params);
        } catch (\Throwable $e) {
            // unknown entity type or id
            return false;
        }
    }
}
