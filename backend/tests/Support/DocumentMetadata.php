<?php

namespace Tests\Support;

final class DocumentMetadata
{
    public static function append(string $metadata, array $entities, array $enums = []): string
    {
        $types = '';
        $sets = '';
        foreach ($entities as $entity => $fields) {
            $properties = '';
            foreach ($fields as $name => $type) {
                $properties .= "<Property Name=\"{$name}\" Type=\"{$type}\"/>";
            }
            $types .= "<EntityType Name=\"{$entity}\">{$properties}</EntityType>";
            $sets .= "<EntitySet Name=\"{$entity}\" EntityType=\"StandardODATA.{$entity}\"/>";
        }

        foreach ($enums as $enum => $members) {
            $values = '';
            foreach ($members as $index => $member) {
                $values .= "<Member Name=\"{$member}\" Value=\"{$index}\"/>";
            }
            $types .= "<EnumType Name=\"{$enum}\">{$values}</EnumType>";
        }

        return str_replace(
            ['<EntityContainer Name="Container">', '</EntityContainer>'],
            [$types.'<EntityContainer Name="Container">', $sets.'</EntityContainer>'],
            $metadata,
        );
    }
}
