<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributesHyvaCheckout\Test\Magento\Observer;

use MageOS\CustomerCustomAttributesHyvaCheckout\Observer\RegisterModuleForHyvaConfig;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use PHPUnit\Framework\TestCase;

class RegisterModuleForHyvaConfigTest extends TestCase
{
    public function testTheModuleIsAddedWithItsPathRelativeToMagento(): void
    {
        $config = new DataObject(['extensions' => [['src' => 'vendor/other/module']]]);

        $this->observer(BP . '/vendor/mage-os/module-x')->execute(new Observer(['config' => $config]));

        self::assertSame([['src' => 'vendor/other/module'], ['src' => 'vendor/mage-os/module-x']], $config->getData('extensions'));
    }

    public function testAnUnregisteredModuleChangesNothing(): void
    {
        $config = new DataObject();

        $this->observer(null)->execute(new Observer(['config' => $config]));

        self::assertFalse($config->hasData('extensions'));
    }

    private function observer(?string $path): RegisterModuleForHyvaConfig
    {
        $registrar = $this->createStub(ComponentRegistrar::class);
        $registrar->method('getPath')->willReturn($path);
        return new RegisterModuleForHyvaConfig($registrar);
    }
}
