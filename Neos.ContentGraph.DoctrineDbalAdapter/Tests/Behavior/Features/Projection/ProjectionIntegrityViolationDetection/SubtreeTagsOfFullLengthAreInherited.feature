Feature: Run integrity violation detection regarding the inheritance of subtree tags of different lengths

  As a user of the CR I want subtree tags to be checked correctly up to their maximum length of 36 characters

  Background:
    Given using the following content dimensions:
      | Identifier | Values      | Generalizations |
      | language   | de, gsw, fr | gsw->de         |
    And using the following node types:
    """yaml
    'Neos.ContentRepository.Testing:Document': []
    """
    And using identifier "default", I define a content repository
    And I am in content repository "default"
    And the command CreateRootWorkspace is executed with payload:
      | Key                  | Value                |
      | workspaceName        | "live"               |
      | newContentStreamId   | "cs-identifier"      |
    And I am in workspace "live" and dimension space point {"language":"de"}
    And the command CreateRootNodeAggregateWithNode is executed with payload:
      | Key             | Value                         |
      | nodeAggregateId | "lady-eleonode-rootford"      |
      | nodeTypeName    | "Neos.ContentRepository:Root" |

  Scenario Outline: Tag a subtree and leave the inherited subtree tags intact
    When the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                                     |
      | nodeAggregateId           | "sir-david-nodenborough"                  |
      | nodeTypeName              | "Neos.ContentRepository.Testing:Document" |
      | originDimensionSpacePoint | {"language":"de"}                         |
      | parentNodeAggregateId     | "lady-eleonode-rootford"                  |
    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                                     |
      | nodeAggregateId           | "sir-nodeward-nodington-iii"              |
      | nodeTypeName              | "Neos.ContentRepository.Testing:Document" |
      | originDimensionSpacePoint | {"language":"de"}                         |
      | parentNodeAggregateId     | "sir-david-nodenborough"                  |
    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                                     |
      | nodeAggregateId           | "nody-mc-nodeface"                        |
      | nodeTypeName              | "Neos.ContentRepository.Testing:Document" |
      | originDimensionSpacePoint | {"language":"de"}                         |
      | parentNodeAggregateId     | "sir-nodeward-nodington-iii"              |
    And the command TagSubtree is executed with payload:
      | Key                          | Value                    |
      | nodeAggregateId              | "sir-david-nodenborough" |
      | coveredDimensionSpacePoint   | {"language":"de"}        |
      | nodeVariantSelectionStrategy | "allVariants"            |
      | tag                          | "<tag>"                  |
    And I run integrity violation detection
    Then I expect the integrity violation detection result to contain exactly 0 errors

    Examples:
      | tag                                  |
      | disabled                             |
      | thirty-six-characters-long-tag-value |

  Scenario Outline: Tag a subtree and remove an inherited subtree tag manually
    When the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                                     |
      | nodeAggregateId           | "sir-david-nodenborough"                  |
      | nodeTypeName              | "Neos.ContentRepository.Testing:Document" |
      | originDimensionSpacePoint | {"language":"de"}                         |
      | parentNodeAggregateId     | "lady-eleonode-rootford"                  |
    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                                     |
      | nodeAggregateId           | "sir-nodeward-nodington-iii"              |
      | nodeTypeName              | "Neos.ContentRepository.Testing:Document" |
      | originDimensionSpacePoint | {"language":"de"}                         |
      | parentNodeAggregateId     | "sir-david-nodenborough"                  |
    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                                     |
      | nodeAggregateId           | "nody-mc-nodeface"                        |
      | nodeTypeName              | "Neos.ContentRepository.Testing:Document" |
      | originDimensionSpacePoint | {"language":"de"}                         |
      | parentNodeAggregateId     | "sir-nodeward-nodington-iii"              |
    And the command TagSubtree is executed with payload:
      | Key                          | Value                    |
      | nodeAggregateId              | "sir-david-nodenborough" |
      | coveredDimensionSpacePoint   | {"language":"de"}        |
      | nodeVariantSelectionStrategy | "allVariants"            |
      | tag                          | "<tag>"                  |
    And I remove the following subtree tag:
      | Key                   | Value                        |
      | contentStreamId       | "cs-identifier"              |
      | dimensionSpacePoint   | {"language":"de"}            |
      | parentNodeAggregateId | "sir-nodeward-nodington-iii" |
      | childNodeAggregateId  | "nody-mc-nodeface"           |
      | subtreeTag            | "<tag>"                      |
    And I run integrity violation detection
    Then I expect the integrity violation detection result to contain exactly 1 error
    And I expect integrity violation detection result error number 1 to have code 1597837797

    Examples:
      | tag                                  |
      | disabled                             |
      | thirty-six-characters-long-tag-value |
