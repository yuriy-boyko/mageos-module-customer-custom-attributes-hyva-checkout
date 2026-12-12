<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributesHyvaCheckout\Test\Magento\Model;

use Hyva\Checkout\Magewire\Component\AbstractAddressForm;
use Hyva\Checkout\Model\Form\AbstractEntityForm;
use Hyva\Checkout\Model\Form\EntityField\AbstractEntityField;
use Hyva\Checkout\Model\Form\EntityFieldInterface;
use Hyva\Checkout\Model\Form\EntityFormElementInterface;
use MageOS\CustomerCustomAttributes\Model\AddressAttributeProvider;
use MageOS\CustomerCustomAttributes\Model\Dependency\RuleProvider;
use MageOS\CustomerCustomAttributes\Service\ValidateRulesBuilder;
use MageOS\CustomerCustomAttributes\Service\ValueNormalizer;
use MageOS\CustomerCustomAttributes\Service\VisibilityResolver;
use MageOS\CustomerCustomAttributesHyvaCheckout\Model\AttributeVisibilityModifier;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Attribute;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;

class AttributeVisibilityModifierTest extends TestCase
{
    private const RULES = [['parent' => 'delivery', 'option' => '1', 'dependent' => 'floor']];

    /** @var array<string, callable> hook => listener */
    private array $listeners = [];
    /** @var array<string, array<string, mixed>> field code => what the modifier left on it */
    private array $state = [];

    public function testTheMagewireHooksAreRegisteredAndTheBareOnesOnlyWhereHyvaDoesNotRepeatThem(): void
    {
        $this->apply([]);

        $hooks = array_keys($this->listeners);
        foreach (['form:build', 'form:boot:magewire', 'form:updated:magewire', 'form:submitting:magewire', 'form:build:magewire'] as $hook) {
            self::assertContains($hook, $hooks);
        }
        $legacy = !method_exists(AbstractAddressForm::class, 'dispatchLegacyModificationHook');
        self::assertSame($legacy, in_array('form:updated', $hooks, true));
        self::assertSame($legacy, in_array('form:boot', $hooks, true));
    }

    public function testADependentFieldIsHiddenClearedAndNotRequiredUntilItsRuleMatches(): void
    {
        $form = $this->apply(['delivery' => '0', 'floor' => '3'], required: ['floor']);

        ($this->listeners['form:updated:magewire'])($form);

        self::assertSame(['mageos_cca_hidden' => 'hidden'], $this->state['floor']['class']);
        self::assertNull($this->state['floor']['value']);
        self::assertFalse($this->state['floor']['is_required']);
        self::assertSame('1', $this->state['floor']['data-mageos-cca-required']);

        $this->state['delivery']['value'] = '1';
        ($this->listeners['form:updated:magewire'])($form);

        self::assertSame([], $this->state['floor']['class']);
        self::assertTrue($this->state['floor']['is_required']);
    }

    public function testAFieldTheCustomerGroupMayNotSeeIsNotRendered(): void
    {
        $form = $this->apply(['delivery' => '1', 'floor' => '3'], restrictions: ['floor' => [2]]);

        ($this->listeners['form:updated:magewire'])($form);

        self::assertTrue($this->state['floor']['removed']);
        self::assertNull($this->state['floor']['value']);
        self::assertFalse($this->state['delivery']['removed']);
    }

    /**
     * A form with a yes/no attribute "delivery" and a text attribute "floor" that depends on it, with the modifier applied.
     *
     * @param array<string, string> $values
     * @param string[] $required
     * @param array<string, int[]> $restrictions
     */
    private function apply(array $values, array $required = [], array $restrictions = []): AbstractEntityForm
    {
        $attributes = [];
        $fields = [];
        foreach ($values as $code => $value) {
            $attribute = $this->createStub(Attribute::class);
            $attribute->method('getFrontendInput')->willReturn($code === 'delivery' ? 'boolean' : 'text');
            $attribute->method('getValidateRules')->willReturn([]);
            $attributes[$code] = $attribute;
            $fields[$code] = $this->field($code, $value, in_array($code, $required, true));
        }
        $provider = $this->createStub(AddressAttributeProvider::class);
        $provider->method('getUserDefined')->willReturn($attributes);
        $rules = $this->createStub(RuleProvider::class);
        $rules->method('getRules')->willReturn(self::RULES);
        $rules->method('getGroupRestrictions')->willReturn($restrictions);
        $quote = $this->createStub(Quote::class);
        $session = $this->createStub(CheckoutSession::class);
        $session->method('getQuote')->willReturn($quote);

        $form = $this->createStub(AbstractEntityForm::class);
        $form->method('getField')->willReturnCallback(static fn (string $code) => $fields[$code] ?? null);
        $form->method('registerModificationListener')->willReturnCallback(
            function (string $name, string $hook, callable $listener) use ($form) {
                $this->listeners[$hook] = $listener;
                return $form;
            }
        );
        $modifier = new AttributeVisibilityModifier(
            $rules,
            new VisibilityResolver(),
            $provider,
            new ValueNormalizer(),
            $session,
            (new \ReflectionClass(ValidateRulesBuilder::class))->newInstanceWithoutConstructor()
        );
        $modifier->apply($form);
        return $form;
    }

    private function field(string $code, string $value, bool $required): AbstractEntityField
    {
        $this->state[$code] = ['value' => $value, 'removed' => false, 'class' => [], 'is_required' => $required];
        $field = $this->createStub(AbstractEntityField::class);
        $field->method('getValue')->willReturnCallback(fn () => $this->state[$code]['value']);
        $field->method('isRequired')->willReturnCallback(fn () => $this->state[$code]['is_required']);
        $field->method('setValue')->willReturnCallback(function ($value) use ($code, $field) {
            $this->state[$code]['value'] = $value;
            return $field;
        });
        $field->method('getData')->willReturnCallback(
            fn ($key = null) => $this->state[$code][$this->key($key)] ?? null
        );
        $field->method('setData')->willReturnCallback(function ($key, $value = null) use ($code, $field) {
            $this->state[$code][$this->key($key)] = $value;
            return $field;
        });
        $field->method('setAttribute')->willReturnCallback(function ($name, $value = null) use ($code, $field) {
            $this->state[$code][$name] = $value;
            return $field;
        });
        $field->method('hide')->willReturnCallback(function () use ($code, $field) {
            $this->state[$code]['removed'] = true;
            return $field;
        });
        $field->method('show')->willReturnCallback(function () use ($code, $field) {
            $this->state[$code]['removed'] = false;
            return $field;
        });
        return $field;
    }

    private function key(string $key): string
    {
        return match ($key) {
            EntityFormElementInterface::CLASS_WRAPPER => 'class',
            EntityFieldInterface::IS_REQUIRED => 'is_required',
            default => $key,
        };
    }
}
