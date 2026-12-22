<?php

/*
 * This file is part of the Force Login module for Magento2.
 *
 * (c) bitExpert AG
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace BitExpert\ForceCustomerLogin\Test\Unit\Controller;

use BitExpert\ForceCustomerLogin\Controller\HyvaCmsLiveviewHelper;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Class HyvaCmsLiveviewHelperUnitTest
 *
 * @package BitExpert\ForceCustomerLogin\Test\Unit\Controller
 */
class HyvaCmsLiveviewHelperUnitTest extends TestCase
{
    /**
     * @test
     * @dataProvider editorPaths
     */
    public function editorPathIsLiveviewRequest($path)
    {
        $helper = new HyvaCmsLiveviewHelper($this->getModuleManager(true), $this->getObjectManager());

        $this->assertTrue($helper->isLiveviewRequest($path, $this->getRequest([])));
    }

    /**
     * @test
     * @dataProvider otherPaths
     */
    public function otherPathIsNoLiveviewRequest($path)
    {
        $helper = new HyvaCmsLiveviewHelper($this->getModuleManager(true), $this->getObjectManager());

        $this->assertFalse($helper->isLiveviewRequest($path, $this->getRequest([])));
    }

    /**
     * @test
     */
    public function editorPathIsNoLiveviewRequestWithoutHyvaCms()
    {
        $helper = new HyvaCmsLiveviewHelper($this->getModuleManager(false), $this->getObjectManager());

        $this->assertFalse($helper->isLiveviewRequest('/en/liveview-editor/ajax/content', $this->getRequest([])));
    }

    /**
     * @test
     */
    public function validPreviewTokenIsLiveviewRequest()
    {
        $validator = $this->getPreviewValidator(true);
        $helper = new HyvaCmsLiveviewHelper($this->getModuleManager(true), $this->getObjectManager($validator));
        $request = $this->getRequest(['liveview_preview' => 'token', 'type' => 'cms_page', 'id' => '5']);

        $this->assertTrue($helper->isLiveviewRequest('/en/about-us', $request));
        $this->assertSame(['token', 'cms_page', '5', '', ''], $validator->arguments);
    }

    /**
     * @test
     */
    public function invalidPreviewTokenIsNoLiveviewRequest()
    {
        $helper = new HyvaCmsLiveviewHelper(
            $this->getModuleManager(true),
            $this->getObjectManager($this->getPreviewValidator(false))
        );
        $request = $this->getRequest(['liveview_preview' => 'token', 'type' => 'cms_page', 'id' => '5']);

        $this->assertFalse($helper->isLiveviewRequest('/en/about-us', $request));
    }

    /**
     * @test
     */
    public function failingPreviewValidationIsNoLiveviewRequest()
    {
        $validator = new class {
            public function execute()
            {
                throw new \InvalidArgumentException('Unknown entity type');
            }
        };
        $helper = new HyvaCmsLiveviewHelper($this->getModuleManager(true), $this->getObjectManager($validator));
        $request = $this->getRequest(['liveview_preview' => 'token', 'type' => 'foo', 'id' => '5']);

        $this->assertFalse($helper->isLiveviewRequest('/en/about-us', $request));
    }

    /**
     * @test
     * @dataProvider invalidPreviewRequests
     */
    public function previewTokenIsNotValidatedForInvalidRequest(array $query, $isGet)
    {
        $objectManager = $this->getObjectManager();
        $objectManager->expects($this->never())
            ->method('get');
        $helper = new HyvaCmsLiveviewHelper($this->getModuleManager(true), $objectManager);

        $this->assertFalse($helper->isLiveviewRequest('/en/about-us', $this->getRequest($query, $isGet)));
    }

    /**
     * @test
     */
    public function previewTokenIsNotValidatedWithoutHyvaCms()
    {
        $objectManager = $this->getObjectManager();
        $objectManager->expects($this->never())
            ->method('get');
        $helper = new HyvaCmsLiveviewHelper($this->getModuleManager(false), $objectManager);

        $this->assertFalse($helper->isLiveviewRequest('/en/about-us', $this->getRequest(['liveview_preview' => 'x'])));
    }

    /**
     * @test
     */
    public function previewTokenIsNotValidatedForNonHttpRequest()
    {
        $objectManager = $this->getObjectManager();
        $objectManager->expects($this->never())
            ->method('get');
        $helper = new HyvaCmsLiveviewHelper($this->getModuleManager(true), $objectManager);

        $this->assertFalse(
            $helper->isLiveviewRequest('/en/about-us', $this->createMock(RequestInterface::class))
        );
    }

    /**
     * @return array
     */
    public static function editorPaths()
    {
        return [
            'with store code' => ['/nl/liveview-editor/ajax/content'],
            'without store code' => ['/liveview-editor/preview/compile'],
            'with index.php' => ['/index.php/fr/liveview-editor/create/pagepreview'],
            'upper case' => ['/EN/Liveview-Editor/ajax/single'],
            'store code with underscore' => ['/nl_be/liveview-editor/ajax/content'],
            'long store code' => ['/default/liveview-editor/ajax/content'],
        ];
    }

    /**
     * @return array
     */
    public static function otherPaths()
    {
        return [
            'appended to a standard route' => ['/en/catalog/category/view/id/5/liveview-editor/1'],
            'appended to a page' => ['/en/foo/liveview-editor/'],
            'category page' => ['/en/catalog/category/view/id/5'],
            'admin route' => ['/en/catalog/category/view/id/5/liveview/editor/1'],
        ];
    }

    /**
     * @return array
     */
    public static function invalidPreviewRequests()
    {
        return [
            'no token' => [['type' => 'cms_page', 'id' => '5'], true],
            'empty token' => [['liveview_preview' => '', 'type' => 'cms_page', 'id' => '5'], true],
            'token as array' => [['liveview_preview' => ['x'], 'type' => 'cms_page', 'id' => '5'], true],
            'id as array' => [['liveview_preview' => 'x', 'type' => 'cms_page', 'id' => ['5']], true],
            'post request' => [['liveview_preview' => 'x', 'type' => 'cms_page', 'id' => '5'], false],
        ];
    }

    /**
     * @param bool $enabled
     * @return MockObject|ModuleManager
     */
    private function getModuleManager($enabled)
    {
        $moduleManager = $this->createMock(ModuleManager::class);
        $moduleManager->method('isEnabled')
            ->with(HyvaCmsLiveviewHelper::MODULE_NAME)
            ->willReturn($enabled);

        return $moduleManager;
    }

    /**
     * @param object|null $validator
     * @return MockObject|ObjectManagerInterface
     */
    private function getObjectManager($validator = null)
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        if ($validator !== null) {
            $objectManager->expects($this->once())
                ->method('get')
                ->with(HyvaCmsLiveviewHelper::PREVIEW_VALIDATOR)
                ->willReturn($validator);
        }

        return $objectManager;
    }

    /**
     * Stands in for Hyvä's IsValidPreview, which is not installed here.
     *
     * @param bool $isValid
     * @return object
     */
    private function getPreviewValidator($isValid)
    {
        return new class ($isValid) {
            /**
             * @var array
             */
            public $arguments = [];
            /**
             * @var bool
             */
            private $isValid;

            public function __construct($isValid)
            {
                $this->isValid = $isValid;
            }

            public function execute(...$arguments)
            {
                $this->arguments = $arguments;
                return $this->isValid;
            }
        };
    }

    /**
     * @param array $query
     * @param bool $isGet
     * @return MockObject|Http
     */
    private function getRequest(array $query, $isGet = true)
    {
        $request = $this->createMock(Http::class);
        $request->method('isGet')
            ->willReturn($isGet);
        $request->method('getQuery')
            ->willReturnCallback(static function ($key, $default) use ($query) {
                return $query[$key] ?? $default;
            });

        return $request;
    }
}
