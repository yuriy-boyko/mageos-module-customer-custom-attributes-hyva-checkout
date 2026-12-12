<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributesHyvaCheckout\Test\Magento\Magewire;

use Hyva\Checkout\Model\Magewire\Component\Evaluation\ErrorMessage;
use Hyva\Checkout\Model\Magewire\Component\Evaluation\Success;
use Hyva\Checkout\Model\Magewire\Component\EvaluationResultFactory;
use MageOS\CustomerCustomAttributes\Model\Checkout\CustomerCheckoutAttributes;
use MageOS\CustomerCustomAttributesHyvaCheckout\Magewire\CustomerAttributes;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class CustomerAttributesTest extends TestCase
{
    /** @var CustomerCheckoutAttributes&Stub */
    private CustomerCheckoutAttributes $attributes;
    /** @var CustomerAttributes */
    private CustomerAttributes $component;
    /** @var CheckoutSession&Stub */
    private CheckoutSession $session;

    protected function setUp(): void
    {
        $session = $this->createStub(CheckoutSession::class);
        $session->method('getQuote')->willReturn($this->createStub(Quote::class));
        $this->session = $session;
        $this->attributes = $this->createStub(CustomerCheckoutAttributes::class);
        $this->component = $this->component($this->attributes);
    }

    private function component(CustomerCheckoutAttributes&Stub $attributes): CustomerAttributes
    {
        $attributes->method('getCodesForPosition')->willReturn(['size', 'extras']);
        $attributes->method('getFields')->willReturn([['code' => 'size', 'value' => 'm']]);
        return new CustomerAttributes($this->session, $attributes, 'payment_above');
    }

    /**
     * @return array{CustomerAttributes, CustomerCheckoutAttributes&MockObject} a component whose collaborator expects calls
     */
    private function expecting(): array
    {
        $attributes = $this->createMock(CustomerCheckoutAttributes::class);
        return [$this->component($attributes), $attributes];
    }

    public function testFieldsCarryTheirWireModel(): void
    {
        self::assertSame([['code' => 'size', 'value' => 'm', 'wire' => 'values.size']], $this->component->getFields());
    }

    /**
     * @return array<string, array{mixed, mixed, array<string, mixed>}>
     */
    public static function updates(): array
    {
        return [
            'whole array, Magewire 1' => [['size' => 'l', 'foreign' => 'x'], 'values', ['size' => 'l']],
            'one value, Magewire 3' => ['l', 'size', ['size' => 'l']],
            'unticked box marker is dropped' => [['extras' => ['a', '__rm__']], null, ['extras' => ['a']]],
        ];
    }

    #[DataProvider('updates')]
    public function testOnlyTheValuesOfThisPositionAreSaved(mixed $value, mixed $key, array $saved): void
    {
        [$component, $attributes] = $this->expecting();
        $attributes->expects($this->once())->method('saveValues')->with($this->anything(), $saved);

        self::assertSame(['size' => 'm'], $component->updatedValues($value, $key));
    }

    public function testAListItemSavesTheWholeList(): void
    {
        [$component, $attributes] = $this->expecting();
        $component->values = ['extras' => ['a', 'b']];
        $attributes->expects($this->once())->method('saveValues')->with($this->anything(), ['extras' => ['a', 'b']]);

        $component->updatedValues('b', 'extras.1');
    }

    public function testAValueOfAnotherPositionIsIgnored(): void
    {
        [$component, $attributes] = $this->expecting();
        $attributes->expects($this->never())->method('saveValues');

        $component->updatedValues('x', 'foreign');
    }

    public function testInvalidValuesBlockTheOrderWithEachMessageOnce(): void
    {
        $this->attributes->method('validate')->willReturn(['Size is required.', 'Size is required.']);
        $error = $this->createMock(ErrorMessage::class);
        $error->expects($this->once())->method('withMessage')->with('Size is required.')->willReturnSelf();
        $error->expects($this->once())->method('asError')->willReturnSelf();
        $factory = $this->createStub(EvaluationResultFactory::class);
        $factory->method('createErrorMessage')->willReturn($error);

        self::assertSame($error, $this->component->evaluateCompletion($factory));
    }

    public function testValidValuesLetTheOrderThrough(): void
    {
        $this->attributes->method('validate')->willReturn([]);
        $success = $this->createStub(Success::class);
        $factory = $this->createStub(EvaluationResultFactory::class);
        $factory->method('createSuccess')->willReturn($success);

        self::assertSame($success, $this->component->evaluateCompletion($factory));
    }
}
