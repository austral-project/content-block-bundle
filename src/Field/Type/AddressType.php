<?php

/*
 * This file is part of the Austral ContentBlock Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\ContentBlockBundle\Field\Type;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Exception\InvalidFieldValueException;
use Austral\ContentBlockBundle\Field\AbstractFieldType;
use Austral\ContentBlockBundle\Field\FieldContext;
use Austral\ContentBlockBundle\Value\Address;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Address Field Type.
 *
 * A postal address and its coordinates (data "address" of the value: street, complement, postcode, city, country,
 * latitude, longitude), given as an Address. Option "ratio": value of the style axis ratio of the map.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AddressType extends AbstractFieldType
{
  /**
   * Key of the address in the data of the value.
   */
  public const string DATA_ADDRESS = 'address';

  /**
   * Texts of an address.
   */
  public const array TEXTS = ['street', 'complement', 'postcode', 'city', 'country'];

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'address';
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefault('ratio', null)
      ->setAllowedTypes('ratio', ['null', 'string'])
      ->setAllowedValues('ratio', static fn (?string $ratio): bool => null === $ratio || 1 === preg_match('/^[a-z0-9_-]+\z/', $ratio));
  }

  /**
   * {@inheritDoc}
   */
  public function normalize(ComponentValueInterface $value, FieldContext $context): void
  {
    $address = $value->getDataValue(self::DATA_ADDRESS);
    $address = \is_array($address) ? $address : [];
    $normalized = [];
    foreach (self::TEXTS as $key)
    {
      $text = \is_scalar($address[$key] ?? null) ? trim((string) $address[$key]) : '';
      if ('' !== $text)
      {
        $normalized[$key] = $text;
      }
    }
    foreach (['latitude' => 90, 'longitude' => 180] as $key => $limit)
    {
      $coordinate = $address[$key] ?? null;
      if (null === $coordinate || '' === $coordinate)
      {
        continue;
      }
      $coordinate = self::coordinate($coordinate, $limit);
      if (null === $coordinate)
      {
        throw new InvalidFieldValueException('content_block.field_errors.coordinate', ['%name%' => $key], \sprintf('The %s of the address is not valid.', $key));
      }
      $normalized[$key] = $coordinate;
    }
    $value->setDataValue(self::DATA_ADDRESS, [] === $normalized ? null : $normalized);
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?Address
  {
    $address = $value->getDataValue(self::DATA_ADDRESS);
    if (!\is_array($address))
    {
      return null;
    }
    $texts = [];
    foreach (self::TEXTS as $key)
    {
      $text = \is_scalar($address[$key] ?? null) ? trim((string) $address[$key]) : '';
      $texts[$key] = '' === $text ? null : $text;
    }
    $latitude = self::coordinate($address['latitude'] ?? null, 90);
    $longitude = self::coordinate($address['longitude'] ?? null, 180);
    if ([] === array_filter($texts) && (null === $latitude || null === $longitude))
    {
      return null;
    }
    $ratio = $context->option('ratio');

    return new Address(
      street: $texts['street'],
      complement: $texts['complement'],
      postcode: $texts['postcode'],
      city: $texts['city'],
      country: $texts['country'],
      latitude: null !== $longitude ? $latitude : null,
      longitude: null !== $latitude ? $longitude : null,
      ratio: \is_string($ratio) ? $ratio : null,
    );
  }

  /**
   * coordinate
   *
   * @param mixed $coordinate
   * @param int   $limit      90 for a latitude, 180 for a longitude
   *
   * @return float|null
   */
  private static function coordinate(mixed $coordinate, int $limit): ?float
  {
    $coordinate = \is_string($coordinate) ? str_replace(',', '.', trim($coordinate)) : $coordinate;
    if (!is_numeric($coordinate))
    {
      return null;
    }
    $coordinate = (float) $coordinate;

    return abs($coordinate) <= $limit ? $coordinate : null;
  }
}
