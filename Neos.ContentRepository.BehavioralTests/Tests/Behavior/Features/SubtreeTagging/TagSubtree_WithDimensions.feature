Feature: Tag subtree with dimensions

  As a user of the CR I want to tag a node and expect its descendants to also be tagged.

  These are the test cases with dimensions being involved

  Background:
    Given using the following content dimensions:
      | Identifier | Values                | Generalizations                     |
      | language   | mul, de, en, gsw, ltz | ltz->de->mul, gsw->de->mul, en->mul |
    And using the following node types:
    """yaml
    'Neos.ContentRepository.Testing:Document': {}
    """
    And using identifier "default", I define a content repository
    And I am in content repository "default"
    And I am user identified by "initiating-user-identifier"
    And the command CreateRootWorkspace is executed with payload:
      | Key                  | Value                |
      | workspaceName        | "live"               |
      | newContentStreamId   | "cs-identifier"      |
    And I am in workspace "live"
    And the command CreateRootNodeAggregateWithNode is executed with payload:
      | Key             | Value                         |
      | nodeAggregateId | "root"                        |
      | nodeTypeName    | "Neos.ContentRepository:Root" |
    And the following CreateNodeAggregateWithNode commands are executed:
      | nodeAggregateId | nodeTypeName                            | parentNodeAggregateId | nodeName | originDimensionSpacePoint |
      | a               | Neos.ContentRepository.Testing:Document | root                  | a        | {"language":"mul"}        |
      | a1              | Neos.ContentRepository.Testing:Document | a                     | a1       | {"language":"de"}         |
      | a1a             | Neos.ContentRepository.Testing:Document | a1                    | a1a      | {"language":"de"}         |

  Scenario: Subtree tags are properly copied upon node specializations
    Given I am in dimension space point {"language":"de"}

    When the command CreateNodeVariant is executed with payload:
      | Key             | Value              |
      | nodeAggregateId | "a1"               |
      | sourceOrigin    | {"language":"de"}  |
      | targetOrigin    | {"language":"mul"} |

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "a1"                 |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag1"               |

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "a1a"                |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag2"               |

    When the command CreateNodeVariant is executed with payload:
      | Key             | Value              |
      | nodeAggregateId | "a1a"              |
      | sourceOrigin    | {"language":"de"}  |
      | targetOrigin    | {"language":"mul"} |


    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{"language":"mul"}
    And I expect this node to have the following subtree with tags:
    """
    a
     a1 (tag1*)
      a1a (tag2*,tag1)
    """

    When I am in dimension space point {"language":"mul"}
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{"language":"mul"}
    And I expect this node to have the following subtree with tags:
    """
    a
     a1
      a1a (tag2*)
    """

  Scenario: Subtree tags are properly copied upon node generalizations
    Given I am in dimension space point {"language":"de"}

    When the command CreateNodeVariant is executed with payload:
      | Key             | Value              |
      | nodeAggregateId | "a"                |
      | sourceOrigin    | {"language":"mul"} |
      | targetOrigin    | {"language":"de"}  |

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "a"                  |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag1"               |

    Given I am in dimension space point {"language":"mul"}

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "a"                  |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag2"               |

    When the command CreateNodeVariant is executed with payload:
      | Key             | Value              |
      | nodeAggregateId | "a1"               |
      | sourceOrigin    | {"language":"de"}  |
      | targetOrigin    | {"language":"mul"} |

    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{"language":"mul"}
    And I expect this node to have the following subtree with tags:
    """
    a (tag2*)
     a1 (tag2)
    """

    When I am in dimension space point {"language":"de"}
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{"language":"de"}
    And I expect this node to have the following subtree with tags:
    """
    a (tag1*,tag2*)
     a1 (tag1,tag2)
      a1a (tag1,tag2)
    """

  Scenario: Node generalizations inherit subtree tags which the parent only inherits itself
    When the command CreateNodeVariant is executed with payload:
      | Key             | Value              |
      | nodeAggregateId | "a1"               |
      | sourceOrigin    | {"language":"de"}  |
      | targetOrigin    | {"language":"mul"} |

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "a"                  |
      | coveredDimensionSpacePoint   | {"language":"mul"}   |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag1"               |

    # in "mul" the parent "a1" does not carry the tag explicitly but inherits it from "a"
    When the command CreateNodeVariant is executed with payload:
      | Key             | Value              |
      | nodeAggregateId | "a1a"              |
      | sourceOrigin    | {"language":"de"}  |
      | targetOrigin    | {"language":"mul"} |

    When I am in dimension space point {"language":"mul"}
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{"language":"mul"}
    And I expect this node to have the following subtree with tags:
    """
    a (tag1*)
     a1 (tag1)
      a1a (tag1)
    """

  Scenario: Tagging the parent of a node generalization which already inherits the tag
    When the command CreateNodeVariant is executed with payload:
      | Key             | Value              |
      | nodeAggregateId | "a1"               |
      | sourceOrigin    | {"language":"de"}  |
      | targetOrigin    | {"language":"mul"} |

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "a"                  |
      | coveredDimensionSpacePoint   | {"language":"mul"}   |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag1"               |

    # in "mul" the parent "a1" does not carry the tag explicitly but inherits it from "a"
    When the command CreateNodeVariant is executed with payload:
      | Key             | Value              |
      | nodeAggregateId | "a1a"              |
      | sourceOrigin    | {"language":"de"}  |
      | targetOrigin    | {"language":"mul"} |

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "a1"                 |
      | coveredDimensionSpacePoint   | {"language":"mul"}   |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag1"               |

    When I am in dimension space point {"language":"mul"}
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{"language":"mul"}
    And I expect this node to have the following subtree with tags:
    """
    a (tag1*)
     a1 (tag1*)
      a1a (tag1)
    """

    # the generalization still inherits the tag from its parent once the grandparent is untagged
    When the command UntagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "a"                  |
      | coveredDimensionSpacePoint   | {"language":"mul"}   |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag1"               |

    When I am in dimension space point {"language":"mul"}
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{"language":"mul"}
    And I expect this node to have the following subtree with tags:
    """
    a
     a1 (tag1*)
      a1a (tag1)
    """

  Scenario: Moving the parent of a node generalization between parents with the same tag
    Given the following CreateNodeAggregateWithNode commands are executed:
      | nodeAggregateId | nodeTypeName                            | parentNodeAggregateId | nodeName | originDimensionSpacePoint |
      | b               | Neos.ContentRepository.Testing:Document | root                  | b        | {"language":"mul"}        |

    When the command CreateNodeVariant is executed with payload:
      | Key             | Value              |
      | nodeAggregateId | "a1"               |
      | sourceOrigin    | {"language":"de"}  |
      | targetOrigin    | {"language":"mul"} |

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "a"                  |
      | coveredDimensionSpacePoint   | {"language":"mul"}   |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag1"               |

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "b"                  |
      | coveredDimensionSpacePoint   | {"language":"mul"}   |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag1"               |

    # in "mul" the parent "a1" does not carry the tag explicitly but inherits it from "a"
    When the command CreateNodeVariant is executed with payload:
      | Key             | Value              |
      | nodeAggregateId | "a1a"              |
      | sourceOrigin    | {"language":"de"}  |
      | targetOrigin    | {"language":"mul"} |

    And the command MoveNodeAggregate is executed with payload:
      | Key                          | Value              |
      | nodeAggregateId              | "a1"               |
      | dimensionSpacePoint          | {"language":"mul"} |
      | newParentNodeAggregateId     | "b"                |
      | relationDistributionStrategy | "gatherAll"        |

    When I am in dimension space point {"language":"mul"}
    Then I expect node aggregate identifier "b" to lead to node cs-identifier;b;{"language":"mul"}
    And I expect this node to have the following subtree with tags:
    """
    b (tag1*)
     a1 (tag1)
      a1a (tag1)
    """

  Scenario: Generalizing an explicitly tagged node whose target parent is explicitly tagged with the same tag
    When the command CreateNodeVariant is executed with payload:
      | Key             | Value              |
      | nodeAggregateId | "a1"               |
      | sourceOrigin    | {"language":"de"}  |
      | targetOrigin    | {"language":"mul"} |

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "a1a"                |
      | coveredDimensionSpacePoint   | {"language":"de"}    |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag1"               |

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "a1"                 |
      | coveredDimensionSpacePoint   | {"language":"mul"}   |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag1"               |

    When the command CreateNodeVariant is executed with payload:
      | Key             | Value              |
      | nodeAggregateId | "a1a"              |
      | sourceOrigin    | {"language":"de"}  |
      | targetOrigin    | {"language":"mul"} |

    When I am in dimension space point {"language":"mul"}
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{"language":"mul"}
    And I expect this node to have the following subtree with tags:
    """
    a
     a1 (tag1*)
      a1a (tag1*)
    """

    When I am in dimension space point {"language":"de"}
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{"language":"mul"}
    And I expect this node to have the following subtree with tags:
    """
    a
     a1 (tag1*)
      a1a (tag1*)
    """

  Scenario: Subtree tags are properly copied upon node variant recreation
    When the command CreateWorkspace is executed with payload:
      | Key                | Value        |
      | workspaceName      | "user-ws"    |
      | baseWorkspaceName  | "live"       |
      | newContentStreamId | "user-cs-id" |
    When the command CreateNodeVariant is executed with payload:
      | Key             | Value              |
      | workspaceName   | "user-ws"          |
      | nodeAggregateId | "a1"               |
      | sourceOrigin    | {"language":"de"}  |
      | targetOrigin    | {"language":"gsw"} |
    When the command CreateNodeVariant is executed with payload:
      | Key             | Value              |
      | workspaceName   | "user-ws"          |
      | nodeAggregateId | "a1a"              |
      | sourceOrigin    | {"language":"de"}  |
      | targetOrigin    | {"language":"gsw"} |
    And the command PublishWorkspace is executed with payload:
      | Key                | Value            |
      | workspaceName      | "user-ws"        |
      | newContentStreamId | "new-user-cs-id" |

    And the command RemoveNodeAggregate is executed with payload:
      | Key                          | Value                |
      | workspaceName                | "user-ws"            |
      | nodeAggregateId              | "a1"                 |
      | coveredDimensionSpacePoint   | {"language":"gsw"}   |
      | nodeVariantSelectionStrategy | "allSpecializations" |

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | workspaceName                | "user-ws"            |
      | nodeAggregateId              | "a"                  |
      | coveredDimensionSpacePoint   | {"language":"de"}    |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag1"               |

    And the command CreateNodeVariant is executed with payload:
      | Key             | Value              |
      | workspaceName   | "user-ws"          |
      | nodeAggregateId | "a1"               |
      | sourceOrigin    | {"language":"de"}  |
      | targetOrigin    | {"language":"gsw"} |
    When the command CreateNodeVariant is executed with payload:
      | Key             | Value              |
      | workspaceName   | "user-ws"          |
      | nodeAggregateId | "a1a"              |
      | sourceOrigin    | {"language":"de"}  |
      | targetOrigin    | {"language":"gsw"} |
    And I am in workspace "user-ws" and dimension space point {"language":"gsw"}
    Then I expect node aggregate identifier "a" to lead to node new-user-cs-id;a;{"language":"mul"}
    And I expect this node to have the following subtree with tags:
    """
    a (tag1*)
     a1 (tag1)
      a1a (tag1)
    """

  Scenario: Untagging preserves inherited tags for each dimension space point
    Given the following CreateNodeAggregateWithNode commands are executed:
      | nodeAggregateId | nodeTypeName                            | parentNodeAggregateId | nodeName | originDimensionSpacePoint |
      | a2              | Neos.ContentRepository.Testing:Document | a                     | a2       | {"language":"mul"}        |
      | a2a             | Neos.ContentRepository.Testing:Document | a2                    | a2a      | {"language":"mul"}        |

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "a"                  |
      | coveredDimensionSpacePoint   | {"language":"de"}    |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag1"               |

    And the command TagSubtree is executed with payload:
      | Key                          | Value              |
      | nodeAggregateId              | "a2"               |
      | coveredDimensionSpacePoint   | {"language":"mul"} |
      | nodeVariantSelectionStrategy | "allVariants"      |
      | tag                          | "tag1"             |

    # untag the explicit tag on "a2" in all dimensions ...
    When the command UntagSubtree is executed with payload:
      | Key                          | Value              |
      | nodeAggregateId              | "a2"               |
      | coveredDimensionSpacePoint   | {"language":"mul"} |
      | nodeVariantSelectionStrategy | "allVariants"      |
      | tag                          | "tag1"             |

    # ... only in "de" it STILL inherits tag1 from "a"
    When I am in dimension space point {"language":"de"}
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{"language":"mul"}
    And I expect this node to have the following subtree with tags:
    """
    a (tag1*)
     a1 (tag1)
      a1a (tag1)
     a2 (tag1)
      a2a (tag1)
    """

    # ... while in "en" there are no tags anymore
    When I am in dimension space point {"language":"en"}
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{"language":"mul"}
    And I expect this node to have the following subtree with tags:
    """
    a
     a2
      a2a
    """

  Scenario: Moving a subtree whose tags differ per dimension space point
    Given the following CreateNodeAggregateWithNode commands are executed:
      | nodeAggregateId | nodeTypeName                            | parentNodeAggregateId | nodeName | originDimensionSpacePoint |
      | a2              | Neos.ContentRepository.Testing:Document | a                     | a2       | {"language":"mul"}        |
      | a2a             | Neos.ContentRepository.Testing:Document | a2                    | a2a      | {"language":"mul"}        |
      | a2a1            | Neos.ContentRepository.Testing:Document | a2a                   | a2a1     | {"language":"mul"}        |
      | b               | Neos.ContentRepository.Testing:Document | root                  | b        | {"language":"mul"}        |

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "a"                  |
      | coveredDimensionSpacePoint   | {"language":"mul"}   |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag1"               |

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "a"                  |
      | coveredDimensionSpacePoint   | {"language":"de"}    |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag2"               |

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "a2a"                |
      | coveredDimensionSpacePoint   | {"language":"de"}    |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag2"               |

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "b"                  |
      | coveredDimensionSpacePoint   | {"language":"de"}    |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag3"               |

    And the command TagSubtree is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "b"                  |
      | coveredDimensionSpacePoint   | {"language":"en"}    |
      | nodeVariantSelectionStrategy | "allSpecializations" |
      | tag                          | "tag1"               |

    When the command MoveNodeAggregate is executed with payload:
      | Key                          | Value              |
      | nodeAggregateId              | "a2"               |
      | dimensionSpacePoint          | {"language":"mul"} |
      | newParentNodeAggregateId     | "b"                |
      | relationDistributionStrategy | "gatherAll"        |

    # in "mul" the inherited tag1 is lost
    When I am in dimension space point {"language":"mul"}
    Then I expect node aggregate identifier "b" to lead to node cs-identifier;b;{"language":"mul"}
    And I expect this node to have the following subtree with tags:
    """
    b
     a2
      a2a
       a2a1
    """

    # in "de" tag1 and tag2 are lost and tag3 is gained, but tag2 is kept below the explicitly tagged "a2a"
    When I am in dimension space point {"language":"de"}
    Then I expect node aggregate identifier "b" to lead to node cs-identifier;b;{"language":"mul"}
    And I expect this node to have the following subtree with tags:
    """
    b (tag3*)
     a2 (tag3)
      a2a (tag2*,tag3)
       a2a1 (tag2,tag3)
    """

    # in "en" both parents have tag1, so nothing changes
    When I am in dimension space point {"language":"en"}
    Then I expect node aggregate identifier "b" to lead to node cs-identifier;b;{"language":"mul"}
    And I expect this node to have the following subtree with tags:
    """
    b (tag1*)
     a2 (tag1)
      a2a (tag1)
       a2a1 (tag1)
    """
