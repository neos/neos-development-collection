Feature: Tag and untag subtrees with nested explicit tags, moves and workspaces

  As a user of the CR I want inherited subtree tags to stay correct when the same tag is set explicitly on
  nested nodes, when tagged subtrees are moved and when tags are changed in a workspace.

  These cases cover the projection updating the subtree tags of a whole subtree at once.

  Background:
    Given using no content dimensions
    And using the following node types:
    """yaml
    'Neos.ContentRepository.Testing:Document': {}
    """
    And using identifier "default", I define a content repository
    And I am in content repository "default"
    And I am user identified by "initiating-user-identifier"
    And the command CreateRootWorkspace is executed with payload:
      | Key                | Value           |
      | workspaceName      | "live"          |
      | newContentStreamId | "cs-identifier" |
    And I am in workspace "live" and dimension space point {}
    And the command CreateRootNodeAggregateWithNode is executed with payload:
      | Key             | Value                         |
      | nodeAggregateId | "root"                        |
      | nodeTypeName    | "Neos.ContentRepository:Root" |
    And the following CreateNodeAggregateWithNode commands are executed:
      | nodeAggregateId | nodeTypeName                            | parentNodeAggregateId |
      | a               | Neos.ContentRepository.Testing:Document | root                  |
      | a1              | Neos.ContentRepository.Testing:Document | a                     |
      | a1a             | Neos.ContentRepository.Testing:Document | a1                    |
      | a1a1            | Neos.ContentRepository.Testing:Document | a1a                   |
      | a1a1a           | Neos.ContentRepository.Testing:Document | a1a1                  |
      | a1b             | Neos.ContentRepository.Testing:Document | a1                    |
      | a2              | Neos.ContentRepository.Testing:Document | a                     |
      | b               | Neos.ContentRepository.Testing:Document | root                  |

  Scenario: Untagging a node whose descendant is explicitly tagged with the same tag
    When the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1"          |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |
    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1a1"        |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |
    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1a"         |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag2"        |
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a
     a1 (tag1*)
      a1a (tag2*,tag1)
       a1a1 (tag1*,tag2)
        a1a1a (tag1,tag2)
      a1b (tag1)
     a2
    """

    When the command UntagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1"          |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a
     a1
      a1a (tag2*)
       a1a1 (tag1*,tag2)
        a1a1a (tag1,tag2)
      a1b
     a2
    """

    When the command UntagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1a1"        |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a
     a1
      a1a (tag2*)
       a1a1 (tag2)
        a1a1a (tag2)
      a1b
     a2
    """

  Scenario: Untagging a node whose parent carries the same tag
    When the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a"           |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |
    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1"          |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |
    And the command UntagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1"          |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a (tag1*)
     a1 (tag1)
      a1a (tag1)
       a1a1 (tag1)
        a1a1a (tag1)
      a1b (tag1)
     a2 (tag1)
    """

    When the command UntagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a"           |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a
     a1
      a1a
       a1a1
        a1a1a
      a1b
     a2
    """

  Scenario: Moving a subtree out of and back into a tagged node keeps nested explicit tags inherited below them
    When the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1"          |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |
    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1a1"        |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |
    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1a"         |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag2"        |

    When the command MoveNodeAggregate is executed with payload:
      | Key                      | Value |
      | nodeAggregateId          | "a1a" |
      | newParentNodeAggregateId | "b"   |
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a
     a1 (tag1*)
      a1b (tag1)
     a2
    """
    And I expect node aggregate identifier "b" to lead to node cs-identifier;b;{}
    And I expect this node to have the following subtree with tags:
    """
    b
     a1a (tag2*)
      a1a1 (tag1*,tag2)
       a1a1a (tag1,tag2)
    """

    When the command MoveNodeAggregate is executed with payload:
      | Key                      | Value |
      | nodeAggregateId          | "a1a" |
      | newParentNodeAggregateId | "a1"  |
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a
     a1 (tag1*)
      a1b (tag1)
      a1a (tag2*,tag1)
       a1a1 (tag1*,tag2)
        a1a1a (tag1,tag2)
     a2
    """
    And I expect node aggregate identifier "b" to lead to node cs-identifier;b;{}
    And I expect this node to have the following subtree with tags:
    """
    b
    """

  Scenario: Moving a subtree with several tags and nested explicit tags in a workspace does not change live until published
    When the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a"           |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |

    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1a"         |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag2"        |

    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1a1"        |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |

    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "b"           |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag2"        |

    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "b"           |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag3"        |

    And the command CreateWorkspace is executed with payload:
      | Key                | Value                |
      | workspaceName      | "user-test"          |
      | baseWorkspaceName  | "live"               |
      | newContentStreamId | "user-cs-identifier" |

    # a1a loses tag1, gains tag3 and keeps its explicit tag2, which b has as well; a1a1 keeps its explicit tag1
    When the command MoveNodeAggregate is executed with payload:
      | Key                      | Value       |
      | workspaceName            | "user-test" |
      | nodeAggregateId          | "a1a"       |
      | newParentNodeAggregateId | "b"         |

    When I am in workspace "live" and dimension space point {}
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a (tag1*)
     a1 (tag1)
      a1a (tag2*,tag1)
       a1a1 (tag1*,tag2)
        a1a1a (tag1,tag2)
      a1b (tag1)
     a2 (tag1)
    """

    And I expect node aggregate identifier "b" to lead to node cs-identifier;b;{}
    And I expect this node to have the following subtree with tags:
    """
    b (tag2*,tag3*)
    """

    When I am in workspace "user-test" and dimension space point {}
    Then I expect node aggregate identifier "a" to lead to node user-cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a (tag1*)
     a1 (tag1)
      a1b (tag1)
     a2 (tag1)
    """

    And I expect node aggregate identifier "b" to lead to node user-cs-identifier;b;{}
    And I expect this node to have the following subtree with tags:
    """
    b (tag2*,tag3*)
     a1a (tag2*,tag3)
      a1a1 (tag1*,tag2,tag3)
       a1a1a (tag1,tag2,tag3)
    """

    When the command PublishWorkspace is executed with payload:
      | Key                | Value         |
      | workspaceName      | "user-test"   |
      | newContentStreamId | "user-cs-new" |

    When I am in workspace "live" and dimension space point {}
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a (tag1*)
     a1 (tag1)
      a1b (tag1)
     a2 (tag1)
    """

    And I expect node aggregate identifier "b" to lead to node cs-identifier;b;{}
    And I expect this node to have the following subtree with tags:
    """
    b (tag2*,tag3*)
     a1a (tag2*,tag3)
      a1a1 (tag1*,tag2,tag3)
       a1a1a (tag1,tag2,tag3)
    """

  Scenario: Untagging a node with several descendants on different levels which are explicitly tagged with the same tag
    Given the following CreateNodeAggregateWithNode commands are executed:
      | nodeAggregateId | nodeTypeName                            | parentNodeAggregateId |
      | a2a             | Neos.ContentRepository.Testing:Document | a2                    |
      | a3              | Neos.ContentRepository.Testing:Document | a                     |
      | a3a             | Neos.ContentRepository.Testing:Document | a3                    |

    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a"           |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |

    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1a"         |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |

    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1a1"        |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |

    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a2"          |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |

    And the command CreateWorkspace is executed with payload:
      | Key                | Value                |
      | workspaceName      | "user-test"          |
      | baseWorkspaceName  | "live"               |
      | newContentStreamId | "user-cs-identifier" |

    When the command UntagSubtree is executed with payload:
      | Key                          | Value         |
      | workspaceName                | "user-test"   |
      | nodeAggregateId              | "a"           |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |

    When I am in workspace "live" and dimension space point {}
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a (tag1*)
     a1 (tag1)
      a1a (tag1*)
       a1a1 (tag1*)
        a1a1a (tag1)
      a1b (tag1)
     a2 (tag1*)
      a2a (tag1)
     a3 (tag1)
      a3a (tag1)
    """

    When I am in workspace "user-test" and dimension space point {}
    Then I expect node aggregate identifier "a" to lead to node user-cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a
     a1
      a1a (tag1*)
       a1a1 (tag1*)
        a1a1a (tag1)
      a1b
     a2 (tag1*)
      a2a (tag1)
     a3
      a3a
    """

  Scenario: Moving a subtree out of a node with several tags keeps all of them inherited below explicitly tagged descendants
    When the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a"           |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |

    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a"           |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag2"        |

    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1a"         |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |

    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1a"         |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag2"        |

    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1b"         |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag2"        |

    When the command MoveNodeAggregate is executed with payload:
      | Key                      | Value |
      | nodeAggregateId          | "a1"  |
      | newParentNodeAggregateId | "b"   |

    Then I expect node aggregate identifier "b" to lead to node cs-identifier;b;{}
    And I expect this node to have the following subtree with tags:
    """
    b
     a1
      a1a (tag1*,tag2*)
       a1a1 (tag1,tag2)
        a1a1a (tag1,tag2)
      a1b (tag2*)
    """

  Scenario: Tagging and untagging in a workspace does not change live until published
    When the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a"           |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |
    And the command CreateWorkspace is executed with payload:
      | Key                | Value                |
      | workspaceName      | "user-test"          |
      | baseWorkspaceName  | "live"               |
      | newContentStreamId | "user-cs-identifier" |

    When the command UntagSubtree is executed with payload:
      | Key                          | Value         |
      | workspaceName                | "user-test"   |
      | nodeAggregateId              | "a"           |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |
    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | workspaceName                | "user-test"   |
      | nodeAggregateId              | "a1"          |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag2"        |

    When I am in workspace "live" and dimension space point {}
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a (tag1*)
     a1 (tag1)
      a1a (tag1)
       a1a1 (tag1)
        a1a1a (tag1)
      a1b (tag1)
     a2 (tag1)
    """

    When I am in workspace "user-test" and dimension space point {}
    Then I expect node aggregate identifier "a" to lead to node user-cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a
     a1 (tag2*)
      a1a (tag2)
       a1a1 (tag2)
        a1a1a (tag2)
      a1b (tag2)
     a2
    """

    When the command PublishWorkspace is executed with payload:
      | Key                | Value         |
      | workspaceName      | "user-test"   |
      | newContentStreamId | "user-cs-new" |
    And I am in workspace "live" and dimension space point {}
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a
     a1 (tag2*)
      a1a (tag2)
       a1a1 (tag2)
        a1a1a (tag2)
      a1b (tag2)
     a2
    """

  Scenario: Tagging a node that already inherits the tag only makes the node itself explicit
    # The descendants of a node always contain its tags, so tagging a node that inherits the tag leaves them unchanged
    When the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1"          |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |
    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1a1"        |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag2"        |
    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1a"         |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a
     a1 (tag1*)
      a1a (tag1*)
       a1a1 (tag2*,tag1)
        a1a1a (tag1,tag2)
      a1b (tag1)
     a2
    """

    # the descendants of a1a still inherit the tag from a1a once a1 is untagged
    When the command UntagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1"          |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a
     a1
      a1a (tag1*)
       a1a1 (tag2*,tag1)
        a1a1a (tag1,tag2)
      a1b
     a2
    """

  Scenario: Tag sets created before a workspace publication are resolved again afterwards
    # Publishing runs a simulation, after which the projection forgets all cached tag sets
    # and must load the existing ones from the database for the following changes
    When the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1"          |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |
    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1a1"        |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag2"        |
    And the command CreateWorkspace is executed with payload:
      | Key                | Value                |
      | workspaceName      | "user-test"          |
      | baseWorkspaceName  | "live"               |
      | newContentStreamId | "user-cs-identifier" |
    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | workspaceName                | "user-test"   |
      | nodeAggregateId              | "b"           |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag3"        |
    And the command PublishWorkspace is executed with payload:
      | Key                | Value         |
      | workspaceName      | "user-test"   |
      | newContentStreamId | "user-cs-new" |

    When I am in workspace "live" and dimension space point {}
    And the command UntagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a1"          |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag1"        |
    And the command TagSubtree is executed with payload:
      | Key                          | Value         |
      | nodeAggregateId              | "a"           |
      | nodeVariantSelectionStrategy | "allVariants" |
      | tag                          | "tag3"        |
    Then I expect node aggregate identifier "a" to lead to node cs-identifier;a;{}
    And I expect this node to have the following subtree with tags:
    """
    a (tag3*)
     a1 (tag3)
      a1a (tag3)
       a1a1 (tag2*,tag3)
        a1a1a (tag2,tag3)
      a1b (tag3)
     a2 (tag3)
    """
    And I expect node aggregate identifier "b" to lead to node cs-identifier;b;{}
    And I expect this node to have the following subtree with tags:
    """
    b (tag3*)
    """
