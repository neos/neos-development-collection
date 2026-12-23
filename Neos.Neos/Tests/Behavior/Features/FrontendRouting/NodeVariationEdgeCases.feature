@flowEntities
Feature: Test cases for node variation edge cases

  Scenario: Create peer variant of node to dimension space point with specializations
    Given using the following content dimensions:
      | Identifier | Values               | Generalizations |
      | example    | source,peer,peerSpec | peerSpec->peer  |
    And using the following node types:
    """yaml
    'Neos.Neos:Sites':
      superTypes:
        'Neos.ContentRepository:Root': true
    'Neos.Neos:Document':
      properties:
        uriPathSegment:
          type: string
    'Neos.Neos:Site':
      superTypes:
        'Neos.Neos:Document': true
    """
    And using identifier "default", I define a content repository
    And I am in content repository "default"
    And I am user identified by "initiating-user-identifier"
    And the command CreateRootWorkspace is executed with payload:
      | Key                | Value           |
      | workspaceName      | "live"          |
      | newContentStreamId | "cs-identifier" |
    And I am in workspace "live" and dimension space point {"example":"source"}
    And the command CreateRootNodeAggregateWithNode is executed with payload:
      | Key             | Value                    |
      | nodeAggregateId | "lady-eleonode-rootford" |
      | nodeTypeName    | "Neos.Neos:Sites"        |
    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                    |
      | nodeAggregateId           | "shernode-homes"         |
      | nodeTypeName              | "Neos.Neos:Site"         |
      | parentNodeAggregateId     | "lady-eleonode-rootford" |
      | originDimensionSpacePoint | {"example":"source"}     |
      | nodeName                  | "site"                   |
    And the command CreateNodeVariant is executed with payload:
      | Key             | Value                |
      | nodeAggregateId | "shernode-homes"     |
      | sourceOrigin    | {"example":"source"} |
      | targetOrigin    | {"example":"peer"}   |
    And the following CreateNodeAggregateWithNode commands are executed:
      | nodeAggregateId      | originDimensionSpacePoint | nodeName          | parentNodeAggregateId | succeedingSiblingNodeAggregateId | nodeTypeName       | initialPropertyValues          |
    # Set up our test subject document
      | nody-mc-nodeface     | {"example":"source"}      | document          | shernode-homes        |                                  | Neos.Neos:Document | {"uriPathSegment": "nody"}     |
    # Let's create some siblings, both in source and target, to check ordering
      | elder-mc-nodeface    | {"example":"source"}      | elder-document    | shernode-homes        | nody-mc-nodeface                 | Neos.Neos:Document | {"uriPathSegment": "elder"}    |
      | youngest-mc-nodeface | {"example":"source"}      | youngest-document | shernode-homes        |                                  | Neos.Neos:Document | {"uriPathSegment": "youngest"} |
      | eldest-mc-nodeface   | {"example":"peer"}        | eldest-document   | shernode-homes        |                                  | Neos.Neos:Document | {"uriPathSegment": "eldest"}   |

    When the command CreateNodeVariant is executed with payload:
      | Key             | Value                |
      | nodeAggregateId | "nody-mc-nodeface"   |
      | sourceOrigin    | {"example":"source"} |
      | targetOrigin    | {"example":"peer"}   |
    And the command CreateNodeVariant is executed with payload:
      | Key                              | Value                |
      | nodeAggregateId                  | "elder-mc-nodeface"  |
      | sourceOrigin                     | {"example":"source"} |
      | targetOrigin                     | {"example":"peer"}   |
      | succeedingSiblingNodeAggregateId | "nody-mc-nodeface"   |
    # Complete the sibling set with a node in the target DSP between the middle and last node
    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                         |
      | nodeAggregateId           | "younger-mc-nodeface"         |
      | nodeTypeName              | "Neos.Neos:Document"          |
      | parentNodeAggregateId     | "shernode-homes"              |
      | originDimensionSpacePoint | {"example":"peer"}            |
      | nodeName                  | "younger-document"            |
      | initialPropertyValues     | {"uriPathSegment": "younger"} |
    And the command CreateNodeVariant is executed with payload:
      | Key             | Value                  |
      | nodeAggregateId | "youngest-mc-nodeface" |
      | sourceOrigin    | {"example":"source"}   |
      | targetOrigin    | {"example":"peer"}     |

    Then I expect the documenturipath table to contain exactly:
      # source: 65901ded4f068dac14ad0dce4f459b29
      # peer: fbe53ddc3305685fbb4dbf529f283a0e
      # peerSpec: 2ca4fae2f65267c94c85602df0cbb728
      | dimensionspacepointhash            | uripath    | nodeaggregateidpath                                          | nodeaggregateid          | parentnodeaggregateid    | precedingnodeaggregateid | succeedingnodeaggregateid | nodetypename         |
      | "2ca4fae2f65267c94c85602df0cbb728" | ""         | "lady-eleonode-rootford"                                     | "lady-eleonode-rootford" | null                     | null                     | null                      | "Neos.Neos:Sites"    |
      | "65901ded4f068dac14ad0dce4f459b29" | ""         | "lady-eleonode-rootford"                                     | "lady-eleonode-rootford" | null                     | null                     | null                      | "Neos.Neos:Sites"    |
      | "fbe53ddc3305685fbb4dbf529f283a0e" | ""         | "lady-eleonode-rootford"                                     | "lady-eleonode-rootford" | null                     | null                     | null                      | "Neos.Neos:Sites"    |
      | "2ca4fae2f65267c94c85602df0cbb728" | ""         | "lady-eleonode-rootford/shernode-homes"                      | "shernode-homes"         | "lady-eleonode-rootford" | null                     | null                      | "Neos.Neos:Site"     |
      | "65901ded4f068dac14ad0dce4f459b29" | ""         | "lady-eleonode-rootford/shernode-homes"                      | "shernode-homes"         | "lady-eleonode-rootford" | null                     | null                      | "Neos.Neos:Site"     |
      | "fbe53ddc3305685fbb4dbf529f283a0e" | ""         | "lady-eleonode-rootford/shernode-homes"                      | "shernode-homes"         | "lady-eleonode-rootford" | null                     | null                      | "Neos.Neos:Site"     |
      | "2ca4fae2f65267c94c85602df0cbb728" | "elder"    | "lady-eleonode-rootford/shernode-homes/elder-mc-nodeface"    | "elder-mc-nodeface"      | "shernode-homes"         | "eldest-mc-nodeface"     | "nody-mc-nodeface"        | "Neos.Neos:Document" |
      | "65901ded4f068dac14ad0dce4f459b29" | "elder"    | "lady-eleonode-rootford/shernode-homes/elder-mc-nodeface"    | "elder-mc-nodeface"      | "shernode-homes"         | null                     | "nody-mc-nodeface"        | "Neos.Neos:Document" |
      | "fbe53ddc3305685fbb4dbf529f283a0e" | "elder"    | "lady-eleonode-rootford/shernode-homes/elder-mc-nodeface"    | "elder-mc-nodeface"      | "shernode-homes"         | "eldest-mc-nodeface"     | "nody-mc-nodeface"        | "Neos.Neos:Document" |
      | "2ca4fae2f65267c94c85602df0cbb728" | "eldest"   | "lady-eleonode-rootford/shernode-homes/eldest-mc-nodeface"   | "eldest-mc-nodeface"     | "shernode-homes"         | null                     | "elder-mc-nodeface"       | "Neos.Neos:Document" |
      | "fbe53ddc3305685fbb4dbf529f283a0e" | "eldest"   | "lady-eleonode-rootford/shernode-homes/eldest-mc-nodeface"   | "eldest-mc-nodeface"     | "shernode-homes"         | null                     | "elder-mc-nodeface"       | "Neos.Neos:Document" |
      | "2ca4fae2f65267c94c85602df0cbb728" | "nody"     | "lady-eleonode-rootford/shernode-homes/nody-mc-nodeface"     | "nody-mc-nodeface"       | "shernode-homes"         | "elder-mc-nodeface"      | "younger-mc-nodeface"     | "Neos.Neos:Document" |
      | "65901ded4f068dac14ad0dce4f459b29" | "nody"     | "lady-eleonode-rootford/shernode-homes/nody-mc-nodeface"     | "nody-mc-nodeface"       | "shernode-homes"         | "elder-mc-nodeface"      | "youngest-mc-nodeface"    | "Neos.Neos:Document" |
      | "fbe53ddc3305685fbb4dbf529f283a0e" | "nody"     | "lady-eleonode-rootford/shernode-homes/nody-mc-nodeface"     | "nody-mc-nodeface"       | "shernode-homes"         | "elder-mc-nodeface"      | "younger-mc-nodeface"     | "Neos.Neos:Document" |
      | "2ca4fae2f65267c94c85602df0cbb728" | "younger"  | "lady-eleonode-rootford/shernode-homes/younger-mc-nodeface"  | "younger-mc-nodeface"    | "shernode-homes"         | "nody-mc-nodeface"       | "youngest-mc-nodeface"    | "Neos.Neos:Document" |
      | "fbe53ddc3305685fbb4dbf529f283a0e" | "younger"  | "lady-eleonode-rootford/shernode-homes/younger-mc-nodeface"  | "younger-mc-nodeface"    | "shernode-homes"         | "nody-mc-nodeface"       | "youngest-mc-nodeface"    | "Neos.Neos:Document" |
      | "2ca4fae2f65267c94c85602df0cbb728" | "youngest" | "lady-eleonode-rootford/shernode-homes/youngest-mc-nodeface" | "youngest-mc-nodeface"   | "shernode-homes"         | "younger-mc-nodeface"    | null                      | "Neos.Neos:Document" |
      | "65901ded4f068dac14ad0dce4f459b29" | "youngest" | "lady-eleonode-rootford/shernode-homes/youngest-mc-nodeface" | "youngest-mc-nodeface"   | "shernode-homes"         | "nody-mc-nodeface"       | null                      | "Neos.Neos:Document" |
      | "fbe53ddc3305685fbb4dbf529f283a0e" | "youngest" | "lady-eleonode-rootford/shernode-homes/youngest-mc-nodeface" | "youngest-mc-nodeface"   | "shernode-homes"         | "younger-mc-nodeface"    | null                      | "Neos.Neos:Document" |

  Scenario: Create peer variant of a shortcut with descendants and a parent node aggregate with differing uri path segments
    Given using the following content dimensions:
      | Identifier | Values       | Generalizations |
      | example    | peerA, peerB |                 |
    And using the following node types:
    """yaml
    'Neos.Neos:Sites':
      superTypes:
        'Neos.ContentRepository:Root': true
    'Neos.Neos:Document':
      properties:
        uriPathSegment:
          type: string
    'Neos.Neos:Site':
      superTypes:
        'Neos.Neos:Document': true
    'Neos.Neos:Shortcut':
      superTypes:
        'Neos.Neos:Document': true
      properties:
        targetMode:
          type: string
        target:
          type: string
    'Neos.Neos:ExtendedShortcut':
      superTypes:
        'Neos.Neos:Shortcut': true
        'Neos.Neos:Document': true
    """
    And using identifier "default", I define a content repository
    And I am in content repository "default"
    And I am user identified by "initiating-user-identifier"
    And the command CreateRootWorkspace is executed with payload:
      | Key                | Value           |
      | workspaceName      | "live"          |
      | newContentStreamId | "cs-identifier" |
    And I am in workspace "live" and dimension space point {"example":"peerA"}
    And the command CreateRootNodeAggregateWithNode is executed with payload:
      | Key             | Value                    |
      | nodeAggregateId | "lady-eleonode-rootford" |
      | nodeTypeName    | "Neos.Neos:Sites"        |
    And the following CreateNodeAggregateWithNode commands are executed:
      | nodeAggregateId        | originDimensionSpacePoint | nodeName       | parentNodeAggregateId  | nodeTypeName               | initialPropertyValues                                              |
      | shernode-homes         | {"example":"peerA"}       | site           | lady-eleonode-rootford | Neos.Neos:Site             | {}                                                                 |
      | sir-david-nodenborough | {"example":"peerA"}       | document       | shernode-homes         | Neos.Neos:Document         | {"uriPathSegment": "sir-david-nodenborough"}                       |
      | nody-mc-nodeface       | {"example":"peerA"}       | document       | sir-david-nodenborough | Neos.Neos:ExtendedShortcut | {"targetMode": "parentNode", "uriPathSegment": "nody-mc-nodeface"} |
      | nodimus-mediocre       | {"example":"peerA"}       | child-document | nody-mc-nodeface       | Neos.Neos:Document         | {"uriPathSegment": "nodimus-mediocre"}                             |
    And the command CreateNodeVariant is executed with payload:
      | Key             | Value               |
      | nodeAggregateId | "shernode-homes"    |
      | sourceOrigin    | {"example":"peerA"} |
      | targetOrigin    | {"example":"peerB"} |
    And the command CreateNodeVariant is executed with payload:
      | Key             | Value                    |
      | nodeAggregateId | "sir-david-nodenborough" |
      | sourceOrigin    | {"example":"peerA"}      |
      | targetOrigin    | {"example":"peerB"}      |
    And the command SetNodeProperties is executed with payload:
      | Key                       | Value                                          |
      | nodeAggregateId           | "sir-david-nodenborough"                       |
      | originDimensionSpacePoint | {"example":"peerB"}                            |
      | propertyValues            | {"uriPathSegment": "sir-david-nodenborough-b"} |
    And the command CreateNodeVariant is executed with payload:
      | Key             | Value               |
      | nodeAggregateId | "nody-mc-nodeface"  |
      | sourceOrigin    | {"example":"peerA"} |
      | targetOrigin    | {"example":"peerB"} |
    And the command CreateNodeVariant is executed with payload:
      | Key             | Value               |
      | nodeAggregateId | "nodimus-mediocre"  |
      | sourceOrigin    | {"example":"peerA"} |
      | targetOrigin    | {"example":"peerB"} |
    And the command SetNodeProperties is executed with payload:
      | Key                       | Value                                    |
      | nodeAggregateId           | "nody-mc-nodeface"                       |
      | originDimensionSpacePoint | {"example":"peerA"}                      |
      | propertyValues            | {"uriPathSegment": "nody-mc-nodeface-a"} |
    And the command SetNodeProperties is executed with payload:
      | Key                       | Value                                    |
      | nodeAggregateId           | "nodimus-mediocre"                       |
      | originDimensionSpacePoint | {"example":"peerB"}                      |
      | propertyValues            | {"uriPathSegment": "nodimus-mediocre-b"} |
    And the command SetNodeProperties is executed with payload:
      | Key                       | Value                                    |
      | nodeAggregateId           | "nody-mc-nodeface"                       |
      | originDimensionSpacePoint | {"example":"peerB"}                      |
      | propertyValues            | {"uriPathSegment": "nody-mc-nodeface-b"} |
    Then I expect the documenturipath table to contain exactly:
      # peerA: ce8c33b8706a371bdb180b4c827970d1
      # peerB: 90e084beff988e487bd0fa6c4854e2cf
      | dimensionspacepointhash            | uripath                                                          | nodeaggregateidpath                                                                              | nodeaggregateid          | parentnodeaggregateid    | precedingnodeaggregateid | succeedingnodeaggregateid | nodetypename                 |
      | "90e084beff988e487bd0fa6c4854e2cf" | ""                                                               | "lady-eleonode-rootford"                                                                         | "lady-eleonode-rootford" | null                     | null                     | null                      | "Neos.Neos:Sites"            |
      | "ce8c33b8706a371bdb180b4c827970d1" | ""                                                               | "lady-eleonode-rootford"                                                                         | "lady-eleonode-rootford" | null                     | null                     | null                      | "Neos.Neos:Sites"            |
      | "90e084beff988e487bd0fa6c4854e2cf" | ""                                                               | "lady-eleonode-rootford/shernode-homes"                                                          | "shernode-homes"         | "lady-eleonode-rootford" | null                     | null                      | "Neos.Neos:Site"             |
      | "ce8c33b8706a371bdb180b4c827970d1" | ""                                                               | "lady-eleonode-rootford/shernode-homes"                                                          | "shernode-homes"         | "lady-eleonode-rootford" | null                     | null                      | "Neos.Neos:Site"             |
      | "90e084beff988e487bd0fa6c4854e2cf" | "sir-david-nodenborough-b"                                       | "lady-eleonode-rootford/shernode-homes/sir-david-nodenborough"                                   | "sir-david-nodenborough" | "shernode-homes"         | null                     | null                      | "Neos.Neos:Document"         |
      | "ce8c33b8706a371bdb180b4c827970d1" | "sir-david-nodenborough"                                         | "lady-eleonode-rootford/shernode-homes/sir-david-nodenborough"                                   | "sir-david-nodenborough" | "shernode-homes"         | null                     | null                      | "Neos.Neos:Document"         |
      | "90e084beff988e487bd0fa6c4854e2cf" | "sir-david-nodenborough-b/nody-mc-nodeface-b"                    | "lady-eleonode-rootford/shernode-homes/sir-david-nodenborough/nody-mc-nodeface"                  | "nody-mc-nodeface"       | "sir-david-nodenborough" | null                     | null                      | "Neos.Neos:ExtendedShortcut" |
      | "ce8c33b8706a371bdb180b4c827970d1" | "sir-david-nodenborough/nody-mc-nodeface-a"                      | "lady-eleonode-rootford/shernode-homes/sir-david-nodenborough/nody-mc-nodeface"                  | "nody-mc-nodeface"       | "sir-david-nodenborough" | null                     | null                      | "Neos.Neos:ExtendedShortcut" |
      | "90e084beff988e487bd0fa6c4854e2cf" | "sir-david-nodenborough-b/nody-mc-nodeface-b/nodimus-mediocre-b" | "lady-eleonode-rootford/shernode-homes/sir-david-nodenborough/nody-mc-nodeface/nodimus-mediocre" | "nodimus-mediocre"       | "nody-mc-nodeface"       | null                     | null                      | "Neos.Neos:Document"         |
      | "ce8c33b8706a371bdb180b4c827970d1" | "sir-david-nodenborough/nody-mc-nodeface-a/nodimus-mediocre"     | "lady-eleonode-rootford/shernode-homes/sir-david-nodenborough/nody-mc-nodeface/nodimus-mediocre" | "nodimus-mediocre"       | "nody-mc-nodeface"       | null                     | null                      | "Neos.Neos:Document"         |

  Scenario: Create generalization of node to dimension space point with further generalization and specializations
    Given using the following content dimensions:
      | Identifier | Values                              | Generalizations                                                   |
      | example    | rootGeneral, general, source, specB | source -> general -> rootGeneral, specB -> general -> rootGeneral |
    And using the following node types:
    """yaml
    'Neos.Neos:Sites':
      superTypes:
        'Neos.ContentRepository:Root': true
    'Neos.Neos:Document':
      properties:
        uriPathSegment:
          type: string
    'Neos.Neos:Site':
      superTypes:
        'Neos.Neos:Document': true
    """
    And using identifier "default", I define a content repository
    And I am in content repository "default"
    And I am user identified by "initiating-user-identifier"
    And the command CreateRootWorkspace is executed with payload:
      | Key                | Value           |
      | workspaceName      | "live"          |
      | newContentStreamId | "cs-identifier" |
    And I am in workspace "live" and dimension space point {"example":"source"}
    And the command CreateRootNodeAggregateWithNode is executed with payload:
      | Key             | Value                    |
      | nodeAggregateId | "lady-eleonode-rootford" |
      | nodeTypeName    | "Neos.Neos:Sites"        |
    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                     |
      | nodeAggregateId           | "shernode-homes"          |
      | nodeTypeName              | "Neos.Neos:Site"          |
      | parentNodeAggregateId     | "lady-eleonode-rootford"  |
      | originDimensionSpacePoint | {"example":"rootGeneral"} |
      | nodeName                  | "site"                    |
    And the following CreateNodeAggregateWithNode commands are executed:
      | nodeAggregateId      | originDimensionSpacePoint | nodeName          | parentNodeAggregateId | succeedingSiblingNodeAggregateId | nodeTypeName       | initialPropertyValues          |
    # Let's create some siblings, both in source and target, to check ordering
      | eldest-mc-nodeface   | {"example":"general"}     | eldest-document   | shernode-homes        |                                  | Neos.Neos:Document | {"uriPathSegment": "eldest"}   |
      | nody-mc-nodeface     | {"example":"source"}      | document          | shernode-homes        |                                  | Neos.Neos:Document | {"uriPathSegment": "nody"}     |
      | elder-mc-nodeface    | {"example":"source"}      | elder-document    | shernode-homes        | nody-mc-nodeface                 | Neos.Neos:Document | {"uriPathSegment": "elder"}    |
      | younger-mc-nodeface  | {"example":"general"}     | younger-document  | shernode-homes        |                                  | Neos.Neos:Document | {"uriPathSegment": "younger"}  |
      | youngest-mc-nodeface | {"example":"source"}      | youngest-document | shernode-homes        |                                  | Neos.Neos:Document | {"uriPathSegment": "youngest"} |

    When the command CreateNodeVariant is executed with payload:
      | Key                              | Value                 |
      | nodeAggregateId                  | "nody-mc-nodeface"    |
      | sourceOrigin                     | {"example":"source"}  |
      | targetOrigin                     | {"example":"general"} |
      | succeedingSiblingNodeAggregateId | "younger-mc-nodeface" |
    And the command CreateNodeVariant is executed with payload:
      | Key                              | Value                 |
      | nodeAggregateId                  | "elder-mc-nodeface"   |
      | sourceOrigin                     | {"example":"source"}  |
      | targetOrigin                     | {"example":"general"} |
      | succeedingSiblingNodeAggregateId | "nody-mc-nodeface"    |
    And the command CreateNodeVariant is executed with payload:
      | Key             | Value                  |
      | nodeAggregateId | "youngest-mc-nodeface" |
      | sourceOrigin    | {"example":"source"}   |
      | targetOrigin    | {"example":"general"}  |

    Then I expect the documenturipath table to contain exactly:
      # general: 033e5de7b423f45bb4f5a09f73af839e
      # source: 65901ded4f068dac14ad0dce4f459b29
      # sourceB: 9447118dcac98e2912f66a3387f057a0
      # rootGeneral: f02657442189da118ab86d745842894e
      | dimensionspacepointhash            | uripath    | nodeaggregateidpath                                          | nodeaggregateid          | parentnodeaggregateid    | precedingnodeaggregateid | succeedingnodeaggregateid | nodetypename         |
      | "033e5de7b423f45bb4f5a09f73af839e" | ""         | "lady-eleonode-rootford"                                     | "lady-eleonode-rootford" | null                     | null                     | null                      | "Neos.Neos:Sites"    |
      | "65901ded4f068dac14ad0dce4f459b29" | ""         | "lady-eleonode-rootford"                                     | "lady-eleonode-rootford" | null                     | null                     | null                      | "Neos.Neos:Sites"    |
      | "9447118dcac98e2912f66a3387f057a0" | ""         | "lady-eleonode-rootford"                                     | "lady-eleonode-rootford" | null                     | null                     | null                      | "Neos.Neos:Sites"    |
      | "f02657442189da118ab86d745842894e" | ""         | "lady-eleonode-rootford"                                     | "lady-eleonode-rootford" | null                     | null                     | null                      | "Neos.Neos:Sites"    |
      | "033e5de7b423f45bb4f5a09f73af839e" | ""         | "lady-eleonode-rootford/shernode-homes"                      | "shernode-homes"         | "lady-eleonode-rootford" | null                     | null                      | "Neos.Neos:Site"     |
      | "65901ded4f068dac14ad0dce4f459b29" | ""         | "lady-eleonode-rootford/shernode-homes"                      | "shernode-homes"         | "lady-eleonode-rootford" | null                     | null                      | "Neos.Neos:Site"     |
      | "9447118dcac98e2912f66a3387f057a0" | ""         | "lady-eleonode-rootford/shernode-homes"                      | "shernode-homes"         | "lady-eleonode-rootford" | null                     | null                      | "Neos.Neos:Site"     |
      | "f02657442189da118ab86d745842894e" | ""         | "lady-eleonode-rootford/shernode-homes"                      | "shernode-homes"         | "lady-eleonode-rootford" | null                     | null                      | "Neos.Neos:Site"     |
      | "033e5de7b423f45bb4f5a09f73af839e" | "elder"    | "lady-eleonode-rootford/shernode-homes/elder-mc-nodeface"    | "elder-mc-nodeface"      | "shernode-homes"         | "eldest-mc-nodeface"     | "nody-mc-nodeface"        | "Neos.Neos:Document" |
      | "65901ded4f068dac14ad0dce4f459b29" | "elder"    | "lady-eleonode-rootford/shernode-homes/elder-mc-nodeface"    | "elder-mc-nodeface"      | "shernode-homes"         | "eldest-mc-nodeface"     | "nody-mc-nodeface"        | "Neos.Neos:Document" |
      | "9447118dcac98e2912f66a3387f057a0" | "elder"    | "lady-eleonode-rootford/shernode-homes/elder-mc-nodeface"    | "elder-mc-nodeface"      | "shernode-homes"         | "eldest-mc-nodeface"     | "nody-mc-nodeface"        | "Neos.Neos:Document" |
      | "033e5de7b423f45bb4f5a09f73af839e" | "eldest"   | "lady-eleonode-rootford/shernode-homes/eldest-mc-nodeface"   | "eldest-mc-nodeface"     | "shernode-homes"         | null                     | "elder-mc-nodeface"       | "Neos.Neos:Document" |
      | "65901ded4f068dac14ad0dce4f459b29" | "eldest"   | "lady-eleonode-rootford/shernode-homes/eldest-mc-nodeface"   | "eldest-mc-nodeface"     | "shernode-homes"         | null                     | "elder-mc-nodeface"       | "Neos.Neos:Document" |
      | "9447118dcac98e2912f66a3387f057a0" | "eldest"   | "lady-eleonode-rootford/shernode-homes/eldest-mc-nodeface"   | "eldest-mc-nodeface"     | "shernode-homes"         | null                     | "elder-mc-nodeface"       | "Neos.Neos:Document" |
      | "033e5de7b423f45bb4f5a09f73af839e" | "nody"     | "lady-eleonode-rootford/shernode-homes/nody-mc-nodeface"     | "nody-mc-nodeface"       | "shernode-homes"         | "elder-mc-nodeface"      | "younger-mc-nodeface"     | "Neos.Neos:Document" |
      | "65901ded4f068dac14ad0dce4f459b29" | "nody"     | "lady-eleonode-rootford/shernode-homes/nody-mc-nodeface"     | "nody-mc-nodeface"       | "shernode-homes"         | "elder-mc-nodeface"      | "younger-mc-nodeface"     | "Neos.Neos:Document" |
      | "9447118dcac98e2912f66a3387f057a0" | "nody"     | "lady-eleonode-rootford/shernode-homes/nody-mc-nodeface"     | "nody-mc-nodeface"       | "shernode-homes"         | "elder-mc-nodeface"      | "younger-mc-nodeface"     | "Neos.Neos:Document" |
      | "033e5de7b423f45bb4f5a09f73af839e" | "younger"  | "lady-eleonode-rootford/shernode-homes/younger-mc-nodeface"  | "younger-mc-nodeface"    | "shernode-homes"         | "nody-mc-nodeface"       | "youngest-mc-nodeface"    | "Neos.Neos:Document" |
      | "65901ded4f068dac14ad0dce4f459b29" | "younger"  | "lady-eleonode-rootford/shernode-homes/younger-mc-nodeface"  | "younger-mc-nodeface"    | "shernode-homes"         | "nody-mc-nodeface"       | "youngest-mc-nodeface"    | "Neos.Neos:Document" |
      | "9447118dcac98e2912f66a3387f057a0" | "younger"  | "lady-eleonode-rootford/shernode-homes/younger-mc-nodeface"  | "younger-mc-nodeface"    | "shernode-homes"         | "nody-mc-nodeface"       | "youngest-mc-nodeface"    | "Neos.Neos:Document" |
      | "033e5de7b423f45bb4f5a09f73af839e" | "youngest" | "lady-eleonode-rootford/shernode-homes/youngest-mc-nodeface" | "youngest-mc-nodeface"   | "shernode-homes"         | "younger-mc-nodeface"    | null                      | "Neos.Neos:Document" |
      | "65901ded4f068dac14ad0dce4f459b29" | "youngest" | "lady-eleonode-rootford/shernode-homes/youngest-mc-nodeface" | "youngest-mc-nodeface"   | "shernode-homes"         | "younger-mc-nodeface"    | null                      | "Neos.Neos:Document" |
      | "9447118dcac98e2912f66a3387f057a0" | "youngest" | "lady-eleonode-rootford/shernode-homes/youngest-mc-nodeface" | "youngest-mc-nodeface"   | "shernode-homes"         | "younger-mc-nodeface"    | null                      | "Neos.Neos:Document" |

  Scenario: Delete the node in a virtual specialization and then create the node in that specialization, forcing the edges to be recreated
    Given using the following content dimensions:
      | Identifier | Values                 | Generalizations            |
      | example    | source, spec, leafSpec | leafSpec -> spec -> source |
    And using the following node types:
    """yaml
    'Neos.Neos:Sites':
      superTypes:
        'Neos.ContentRepository:Root': true
    'Neos.Neos:Document':
      properties:
        uriPathSegment:
          type: string
    'Neos.Neos:Site':
      superTypes:
        'Neos.Neos:Document': true
    """
    And using identifier "default", I define a content repository
    And I am in content repository "default"
    And I am user identified by "initiating-user-identifier"
    And the command CreateRootWorkspace is executed with payload:
      | Key                | Value           |
      | workspaceName      | "live"          |
      | newContentStreamId | "cs-identifier" |
    And I am in workspace "live" and dimension space point {"example":"source"}
    And the command CreateRootNodeAggregateWithNode is executed with payload:
      | Key             | Value                    |
      | nodeAggregateId | "lady-eleonode-rootford" |
      | nodeTypeName    | "Neos.Neos:Sites"        |
    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                    |
      | nodeAggregateId           | "shernode-homes"         |
      | nodeTypeName              | "Neos.Neos:Site"         |
      | parentNodeAggregateId     | "lady-eleonode-rootford" |
      | originDimensionSpacePoint | {"example":"source"}     |
      | nodeName                  | "site"                   |
    And the following CreateNodeAggregateWithNode commands are executed:
      | nodeAggregateId      | nodeName          | parentNodeAggregateId | succeedingSiblingNodeAggregateId | nodeTypeName       | initialPropertyValues          |
    # Let's create our test subject...
      | nody-mc-nodeface     | document          | shernode-homes        |                                  | Neos.Neos:Document | {"uriPathSegment": "nody"}     |
    # ...and add some siblings to check orderings. Also, everything gets better with siblings.
      | elder-mc-nodeface    | elder-document    | shernode-homes        | nody-mc-nodeface                 | Neos.Neos:Document | {"uriPathSegment": "elder"}    |
      | eldest-mc-nodeface   | eldest-document   | shernode-homes        | elder-mc-nodeface                | Neos.Neos:Document | {"uriPathSegment": "eldest"}   |
      | younger-mc-nodeface  | younger-document  | shernode-homes        |                                  | Neos.Neos:Document | {"uriPathSegment": "younger"}  |
      | youngest-mc-nodeface | youngest-document | shernode-homes        |                                  | Neos.Neos:Document | {"uriPathSegment": "youngest"} |
    And the command RemoveNodeAggregate is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "nody-mc-nodeface"   |
      | coveredDimensionSpacePoint   | {"example":"spec"}   |
      | nodeVariantSelectionStrategy | "allSpecializations" |

    When the command CreateNodeVariant is executed with payload:
      | Key                              | Value                 |
      | contentStreamId                  | "cs-identifier"       |
      | nodeAggregateId                  | "nody-mc-nodeface"    |
      | sourceOrigin                     | {"example":"source"}  |
      | targetOrigin                     | {"example":"spec"}    |
      | succeedingSiblingNodeAggregateId | "younger-mc-nodeface" |

    Then I expect the documenturipath table to contain exactly:
      # source: 65901ded4f068dac14ad0dce4f459b29
      # spec: 9a723c057afa02982dae9d0b541739be
      # leafSpec: c60c44685475d0e2e4f2b964e6158ce2
      | dimensionspacepointhash            | uripath    | nodeaggregateidpath                                          | nodeaggregateid          | parentnodeaggregateid    | precedingnodeaggregateid | succeedingnodeaggregateid | nodetypename         |
      | "65901ded4f068dac14ad0dce4f459b29" | ""         | "lady-eleonode-rootford"                                     | "lady-eleonode-rootford" | null                     | null                     | null                      | "Neos.Neos:Sites"    |
      | "9a723c057afa02982dae9d0b541739be" | ""         | "lady-eleonode-rootford"                                     | "lady-eleonode-rootford" | null                     | null                     | null                      | "Neos.Neos:Sites"    |
      | "c60c44685475d0e2e4f2b964e6158ce2" | ""         | "lady-eleonode-rootford"                                     | "lady-eleonode-rootford" | null                     | null                     | null                      | "Neos.Neos:Sites"    |
      | "65901ded4f068dac14ad0dce4f459b29" | ""         | "lady-eleonode-rootford/shernode-homes"                      | "shernode-homes"         | "lady-eleonode-rootford" | null                     | null                      | "Neos.Neos:Site"     |
      | "9a723c057afa02982dae9d0b541739be" | ""         | "lady-eleonode-rootford/shernode-homes"                      | "shernode-homes"         | "lady-eleonode-rootford" | null                     | null                      | "Neos.Neos:Site"     |
      | "c60c44685475d0e2e4f2b964e6158ce2" | ""         | "lady-eleonode-rootford/shernode-homes"                      | "shernode-homes"         | "lady-eleonode-rootford" | null                     | null                      | "Neos.Neos:Site"     |
      | "65901ded4f068dac14ad0dce4f459b29" | "elder"    | "lady-eleonode-rootford/shernode-homes/elder-mc-nodeface"    | "elder-mc-nodeface"      | "shernode-homes"         | "eldest-mc-nodeface"     | "nody-mc-nodeface"        | "Neos.Neos:Document" |
      | "9a723c057afa02982dae9d0b541739be" | "elder"    | "lady-eleonode-rootford/shernode-homes/elder-mc-nodeface"    | "elder-mc-nodeface"      | "shernode-homes"         | "eldest-mc-nodeface"     | "nody-mc-nodeface"        | "Neos.Neos:Document" |
      | "c60c44685475d0e2e4f2b964e6158ce2" | "elder"    | "lady-eleonode-rootford/shernode-homes/elder-mc-nodeface"    | "elder-mc-nodeface"      | "shernode-homes"         | "eldest-mc-nodeface"     | "nody-mc-nodeface"        | "Neos.Neos:Document" |
      | "65901ded4f068dac14ad0dce4f459b29" | "eldest"   | "lady-eleonode-rootford/shernode-homes/eldest-mc-nodeface"   | "eldest-mc-nodeface"     | "shernode-homes"         | null                     | "elder-mc-nodeface"       | "Neos.Neos:Document" |
      | "9a723c057afa02982dae9d0b541739be" | "eldest"   | "lady-eleonode-rootford/shernode-homes/eldest-mc-nodeface"   | "eldest-mc-nodeface"     | "shernode-homes"         | null                     | "elder-mc-nodeface"       | "Neos.Neos:Document" |
      | "c60c44685475d0e2e4f2b964e6158ce2" | "eldest"   | "lady-eleonode-rootford/shernode-homes/eldest-mc-nodeface"   | "eldest-mc-nodeface"     | "shernode-homes"         | null                     | "elder-mc-nodeface"       | "Neos.Neos:Document" |
      | "65901ded4f068dac14ad0dce4f459b29" | "nody"     | "lady-eleonode-rootford/shernode-homes/nody-mc-nodeface"     | "nody-mc-nodeface"       | "shernode-homes"         | "elder-mc-nodeface"      | "younger-mc-nodeface"     | "Neos.Neos:Document" |
      | "9a723c057afa02982dae9d0b541739be" | "nody"     | "lady-eleonode-rootford/shernode-homes/nody-mc-nodeface"     | "nody-mc-nodeface"       | "shernode-homes"         | "elder-mc-nodeface"      | "younger-mc-nodeface"     | "Neos.Neos:Document" |
      | "c60c44685475d0e2e4f2b964e6158ce2" | "nody"     | "lady-eleonode-rootford/shernode-homes/nody-mc-nodeface"     | "nody-mc-nodeface"       | "shernode-homes"         | "elder-mc-nodeface"      | "younger-mc-nodeface"     | "Neos.Neos:Document" |
      | "65901ded4f068dac14ad0dce4f459b29" | "younger"  | "lady-eleonode-rootford/shernode-homes/younger-mc-nodeface"  | "younger-mc-nodeface"    | "shernode-homes"         | "nody-mc-nodeface"       | "youngest-mc-nodeface"    | "Neos.Neos:Document" |
      | "9a723c057afa02982dae9d0b541739be" | "younger"  | "lady-eleonode-rootford/shernode-homes/younger-mc-nodeface"  | "younger-mc-nodeface"    | "shernode-homes"         | "nody-mc-nodeface"       | "youngest-mc-nodeface"    | "Neos.Neos:Document" |
      | "c60c44685475d0e2e4f2b964e6158ce2" | "younger"  | "lady-eleonode-rootford/shernode-homes/younger-mc-nodeface"  | "younger-mc-nodeface"    | "shernode-homes"         | "nody-mc-nodeface"       | "youngest-mc-nodeface"    | "Neos.Neos:Document" |
      | "65901ded4f068dac14ad0dce4f459b29" | "youngest" | "lady-eleonode-rootford/shernode-homes/youngest-mc-nodeface" | "youngest-mc-nodeface"   | "shernode-homes"         | "younger-mc-nodeface"    | null                      | "Neos.Neos:Document" |
      | "9a723c057afa02982dae9d0b541739be" | "youngest" | "lady-eleonode-rootford/shernode-homes/youngest-mc-nodeface" | "youngest-mc-nodeface"   | "shernode-homes"         | "younger-mc-nodeface"    | null                      | "Neos.Neos:Document" |
      | "c60c44685475d0e2e4f2b964e6158ce2" | "youngest" | "lady-eleonode-rootford/shernode-homes/youngest-mc-nodeface" | "youngest-mc-nodeface"   | "shernode-homes"         | "younger-mc-nodeface"    | null                      | "Neos.Neos:Document" |

  Scenario: Variants created from disabled source variants must transfer the disabled information like the contentgraph:projection
    # peer variant - not transferred
    # generalization and specialization - transferred
    Given using the following content dimensions:
      | Identifier | Values             | Generalizations    |
      | language   | de, en, gsw, en_US | en_US->en, gsw->de |
    And using the following node types:
    """yaml
    'Neos.Neos:Sites':
      superTypes:
        'Neos.ContentRepository:Root': true
    'Neos.Neos:Document':
      properties:
        uriPathSegment:
          type: string
    'Neos.Neos:Site':
      superTypes:
        'Neos.Neos:Document': true
    """
    And using identifier "default", I define a content repository
    And I am in content repository "default"
    And I am user identified by "initiating-user-identifier"
    And the command CreateRootWorkspace is executed with payload:
      | Key                | Value           |
      | workspaceName      | "live"          |
      | newContentStreamId | "cs-identifier" |
    And I am in workspace "live" and dimension space point {"language":"de"}
    And the command CreateRootNodeAggregateWithNode is executed with payload:
      | Key             | Value                    |
      | nodeAggregateId | "lady-eleonode-rootford" |
      | nodeTypeName    | "Neos.Neos:Sites"        |
    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                    |
      | nodeAggregateId           | "shernode-homes"         |
      | nodeTypeName              | "Neos.Neos:Site"         |
      | parentNodeAggregateId     | "lady-eleonode-rootford" |
      | originDimensionSpacePoint | {"language":"de"}        |
      | nodeName                  | "site"                   |
    And the command CreateNodeVariant is executed with payload:
      | Key             | Value             |
      | nodeAggregateId | "shernode-homes"  |
      | sourceOrigin    | {"language":"de"} |
      | targetOrigin    | {"language":"en"} |

    #
    # peer variant
    #
    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                      |
      | nodeAggregateId           | "hidden-peer"              |
      | nodeTypeName              | "Neos.Neos:Document"       |
      | parentNodeAggregateId     | "shernode-homes"           |
      | originDimensionSpacePoint | {"language":"gsw"}         |
      | initialPropertyValues     | {"uriPathSegment": "peer"} |
    And the command DisableNodeAggregate is executed with payload:
      | Key                          | Value              |
      | nodeAggregateId              | "hidden-peer"      |
      | coveredDimensionSpacePoint   | {"language":"gsw"} |
      | nodeVariantSelectionStrategy | "allVariants"      |
    When the command CreateNodeVariant is executed with payload:
      | Key             | Value                |
      | nodeAggregateId | "hidden-peer"        |
      | sourceOrigin    | {"language":"gsw"}   |
      | targetOrigin    | {"language":"en_US"} |

    #
    # create a specialization
    #
    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                                |
      | nodeAggregateId           | "hidden-specialist"                  |
      | nodeTypeName              | "Neos.Neos:Document"                 |
      | parentNodeAggregateId     | "shernode-homes"                     |
      | originDimensionSpacePoint | {"language":"de"}                    |
      | initialPropertyValues     | {"uriPathSegment": "specialization"} |
    And the command DisableNodeAggregate is executed with payload:
      | Key                          | Value               |
      | nodeAggregateId              | "hidden-specialist" |
      | coveredDimensionSpacePoint   | {"language":"de"}   |
      | nodeVariantSelectionStrategy | "allVariants"       |
    When the command CreateNodeVariant is executed with payload:
      | Key             | Value               |
      | nodeAggregateId | "hidden-specialist" |
      | sourceOrigin    | {"language":"de"}   |
      | targetOrigin    | {"language":"gsw"}  |

    #
    # create a generalization
    #
    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                                |
      | nodeAggregateId           | "hidden-general"                     |
      | nodeTypeName              | "Neos.Neos:Document"                 |
      | parentNodeAggregateId     | "shernode-homes"                     |
      | originDimensionSpacePoint | {"language":"en_US"}                 |
      | initialPropertyValues     | {"uriPathSegment": "generalization"} |
    And the command DisableNodeAggregate is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "hidden-general"     |
      | coveredDimensionSpacePoint   | {"language":"en_US"} |
      | nodeVariantSelectionStrategy | "allVariants"        |
    When the command CreateNodeVariant is executed with payload:
      | Key             | Value                |
      | nodeAggregateId | "hidden-general"     |
      | sourceOrigin    | {"language":"en_US"} |
      | targetOrigin    | {"language":"en"}    |

    # peer variants do not copy subtree tags
    Then I am in dimension space point {"language":"en_US"}
    And I expect the node with aggregate identifier "hidden-peer" to not contain the tag "disabled"

    # specialization & generalization variants copy subtree tags
    Then I am in dimension space point {"language":"gsw"}
    And I expect the node with aggregate identifier "hidden-specialist" to be explicitly tagged "disabled"
    Then I am in dimension space point {"language":"en_US"}
    And I expect the node with aggregate identifier "hidden-general" to be explicitly tagged "disabled"

    And I expect the documenturipath table to contain exactly:
      | uripath          | nodeaggregateid          | dimensionspacepointhash  | disabled |
      | ""               | "lady-eleonode-rootford" | hash{"language":"en_US"} | 0        |
      | ""               | "lady-eleonode-rootford" | hash{"language":"de"}    | 0        |
      | ""               | "lady-eleonode-rootford" | hash{"language":"en"}    | 0        |
      | ""               | "lady-eleonode-rootford" | hash{"language":"gsw"}   | 0        |
      | ""               | "shernode-homes"         | hash{"language":"en_US"} | 0        |
      | ""               | "shernode-homes"         | hash{"language":"de"}    | 0        |
      | ""               | "shernode-homes"         | hash{"language":"en"}    | 0        |
      | ""               | "shernode-homes"         | hash{"language":"gsw"}   | 0        |
      | "generalization" | "hidden-general"         | hash{"language":"en_US"} | 1        |
      | "generalization" | "hidden-general"         | hash{"language":"en"}    | 1        |
      | "peer"           | "hidden-peer"            | hash{"language":"en_US"} | 0        |
      | "peer"           | "hidden-peer"            | hash{"language":"gsw"}   | 1        |
      | "specialization" | "hidden-specialist"      | hash{"language":"de"}    | 1        |
      | "specialization" | "hidden-specialist"      | hash{"language":"gsw"}   | 1        |

  Scenario: Variants created must combine respect the copied tags in with tags inherited from parent in the target dsp
    Given using the following content dimensions:
      | Identifier | Values             | Generalizations    |
      | language   | de, en, gsw, en_US | en_US->en, gsw->de |
    And using the following node types:
    """yaml
    'Neos.Neos:Sites':
      superTypes:
        'Neos.ContentRepository:Root': true
    'Neos.Neos:Document':
      properties:
        uriPathSegment:
          type: string
    'Neos.Neos:Site':
      superTypes:
        'Neos.Neos:Document': true
    """

    And using identifier "default", I define a content repository
    And I am in content repository "default"
    And I am user identified by "initiating-user-identifier"
    And the command CreateRootWorkspace is executed with payload:
      | Key                | Value           |
      | workspaceName      | "live"          |
      | newContentStreamId | "cs-identifier" |
    And I am in workspace "live" and dimension space point {"language":"de"}
    And the command CreateRootNodeAggregateWithNode is executed with payload:
      | Key             | Value                    |
      | nodeAggregateId | "lady-eleonode-rootford" |
      | nodeTypeName    | "Neos.Neos:Sites"        |
    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                    |
      | nodeAggregateId           | "shernode-homes"         |
      | nodeTypeName              | "Neos.Neos:Site"         |
      | parentNodeAggregateId     | "lady-eleonode-rootford" |
      | originDimensionSpacePoint | {"language":"de"}        |
      | nodeName                  | "site"                   |
    And the command CreateNodeVariant is executed with payload:
      | Key             | Value             |
      | nodeAggregateId | "shernode-homes"  |
      | sourceOrigin    | {"language":"de"} |
      | targetOrigin    | {"language":"en"} |
    And A site exists for node name "site"
    And the sites configuration is:
    """yaml
    Neos:
      Neos:
        sites:
          'site':
            preset: default
            uriPathSuffix: ''
            contentDimensions:
              resolver:
                factoryClassName: Neos\Neos\FrontendRouting\DimensionResolution\Resolver\UriPathResolverFactory
                options:
                  segments:
                    -
                      dimensionIdentifier: language
                      dimensionValueMapping:
                        de: de
                        en: en-GB
                        gsw: gsw
                        en_US: en-US
    """
    #
    # peer variant of hidden node below a parent hidden in target dimensions
    #
    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value              |
      | nodeAggregateId           | "peer-parent"      |
      | nodeTypeName              | "Neos.Neos:Site"   |
      | parentNodeAggregateId     | "shernode-homes"   |
      | originDimensionSpacePoint | {"language":"gsw"} |
      | nodeName                  | "peer-parent"      |
    And the command CreateNodeVariant is executed with payload:
      | Key             | Value                |
      | nodeAggregateId | "peer-parent"        |
      | sourceOrigin    | {"language":"gsw"}   |
      | targetOrigin    | {"language":"en_US"} |
    And the command DisableNodeAggregate is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "peer-parent"        |
      | coveredDimensionSpacePoint   | {"language":"en_US"} |
      | nodeVariantSelectionStrategy | "allSpecializations" |

    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                      |
      | nodeAggregateId           | "hidden-peer"              |
      | nodeTypeName              | "Neos.Neos:Document"       |
      | parentNodeAggregateId     | "peer-parent"              |
      | originDimensionSpacePoint | {"language":"gsw"}         |
      | initialPropertyValues     | {"uriPathSegment": "peer"} |
    And the command DisableNodeAggregate is executed with payload:
      | Key                          | Value              |
      | nodeAggregateId              | "hidden-peer"      |
      | coveredDimensionSpacePoint   | {"language":"gsw"} |
      | nodeVariantSelectionStrategy | "allVariants"      |
    When the command CreateNodeVariant is executed with payload:
      | Key             | Value                |
      | nodeAggregateId | "hidden-peer"        |
      | sourceOrigin    | {"language":"gsw"}   |
      | targetOrigin    | {"language":"en_US"} |

    #
    # create a specialization
    #
    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value               |
      | nodeAggregateId           | "specialist-parent" |
      | nodeTypeName              | "Neos.Neos:Site"    |
      | parentNodeAggregateId     | "shernode-homes"    |
      | originDimensionSpacePoint | {"language":"de"}   |
      | nodeName                  | "specialist-parent" |
    And the command CreateNodeVariant is executed with payload:
      | Key             | Value               |
      | nodeAggregateId | "specialist-parent" |
      | sourceOrigin    | {"language":"de"}   |
      | targetOrigin    | {"language":"gsw"}  |
    And the command DisableNodeAggregate is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "specialist-parent"  |
      | coveredDimensionSpacePoint   | {"language":"gsw"}   |
      | nodeVariantSelectionStrategy | "allSpecializations" |

    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                                |
      | nodeAggregateId           | "hidden-specialist"                  |
      | nodeTypeName              | "Neos.Neos:Document"                 |
      | parentNodeAggregateId     | "specialist-parent"                  |
      | originDimensionSpacePoint | {"language":"de"}                    |
      | initialPropertyValues     | {"uriPathSegment": "specialization"} |
    And the command DisableNodeAggregate is executed with payload:
      | Key                          | Value               |
      | nodeAggregateId              | "hidden-specialist" |
      | coveredDimensionSpacePoint   | {"language":"de"}   |
      | nodeVariantSelectionStrategy | "allVariants"       |
    When the command CreateNodeVariant is executed with payload:
      | Key             | Value               |
      | nodeAggregateId | "hidden-specialist" |
      | sourceOrigin    | {"language":"de"}   |
      | targetOrigin    | {"language":"gsw"}  |

    #
    # create a generalization
    #
    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value             |
      | nodeAggregateId           | "general-parent"  |
      | nodeTypeName              | "Neos.Neos:Site"  |
      | parentNodeAggregateId     | "shernode-homes"  |
      | originDimensionSpacePoint | {"language":"en"} |
      | nodeName                  | "general-parent"  |
    And the command CreateNodeVariant is executed with payload:
      | Key             | Value                |
      | nodeAggregateId | "general-parent"     |
      | sourceOrigin    | {"language":"en"}    |
      | targetOrigin    | {"language":"en_US"} |
    And the command DisableNodeAggregate is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "general-parent"     |
      | coveredDimensionSpacePoint   | {"language":"en_US"} |
      | nodeVariantSelectionStrategy | "allSpecializations" |

    And the command CreateNodeAggregateWithNode is executed with payload:
      | Key                       | Value                                |
      | nodeAggregateId           | "hidden-general"                     |
      | nodeTypeName              | "Neos.Neos:Document"                 |
      | parentNodeAggregateId     | "general-parent"                     |
      | originDimensionSpacePoint | {"language":"en_US"}                 |
      | initialPropertyValues     | {"uriPathSegment": "generalization"} |
    And the command DisableNodeAggregate is executed with payload:
      | Key                          | Value                |
      | nodeAggregateId              | "hidden-general"     |
      | coveredDimensionSpacePoint   | {"language":"en_US"} |
      | nodeVariantSelectionStrategy | "allVariants"        |
    When the command CreateNodeVariant is executed with payload:
      | Key             | Value                |
      | nodeAggregateId | "hidden-general"     |
      | sourceOrigin    | {"language":"en_US"} |
      | targetOrigin    | {"language":"en"}    |

    # peer variants do not copy subtree tags
    When I am in dimension space point {"language":"gsw"}
    Then I expect the node with aggregate identifier "peer-parent" to not contain the tag "disabled"
    And the URL "/gsw/peer-parent" should match the node "peer-parent" in dimension '{"language":"gsw"}'
    And the node "peer-parent" in dimension '{"language":"gsw"}' should resolve to URL "/gsw/peer-parent"
    And I expect the node with aggregate identifier "hidden-peer" to be explicitly tagged "disabled"
    And the node "hidden-peer" in dimension '{"language":"gsw"}' should resolve to URL "/gsw/peer-parent/peer"
    And no node should match URL "/gsw/peer-parent/peer"

    When I am in dimension space point {"language":"en_US"}
    Then I expect the node with aggregate identifier "peer-parent" to be explicitly tagged "disabled"
    And the node "peer-parent" in dimension '{"language":"en_US"}' should resolve to URL "/en-US/peer-parent"
    And no node should match URL "/en-US/peer-parent"
    And I expect the node with aggregate identifier "hidden-peer" to inherit the tag "disabled"
    And the node "hidden-peer" in dimension '{"language":"en_US"}' should resolve to URL "/en-US/peer-parent/peer"
    And no node should match URL "/en-US/peer-parent/peer"

    # specialization variants copy subtree tags
    When I am in dimension space point {"language":"de"}
    Then I expect the node with aggregate identifier "specialist-parent" to not contain the tag "disabled"
    And the node "specialist-parent" in dimension '{"language":"de"}' should resolve to URL "/de/specialist-parent"
    And the URL "/de/specialist-parent" should match the node "specialist-parent" in dimension '{"language":"de"}'
    And I expect the node with aggregate identifier "hidden-specialist" to be explicitly tagged "disabled"
    And the node "hidden-specialist" in dimension '{"language":"de"}' should resolve to URL "/de/specialist-parent/specialization"
    And no node should match URL "/de/specialist-parent/specialization"

    When I am in dimension space point {"language":"gsw"}
    Then I expect the node with aggregate identifier "specialist-parent" to be explicitly tagged "disabled"
    And the node "specialist-parent" in dimension '{"language":"gsw"}' should resolve to URL "/gsw/specialist-parent"
    And no node should match URL "/gsw/specialist-parent"
    And I expect the node with aggregate identifier "hidden-specialist" to be explicitly tagged "disabled"
    And the node "hidden-specialist" in dimension '{"language":"gsw"}' should resolve to URL "/gsw/specialist-parent/specialization"
    And no node should match URL "/gsw/specialist-parent/specialization"

    # generalization variants copy subtree tags
    When I am in dimension space point {"language":"en_US"}
    Then I expect the node with aggregate identifier "general-parent" to be explicitly tagged "disabled"
    And the node "general-parent" in dimension '{"language":"en_US"}' should resolve to URL "/en-US/general-parent"
    And no node should match URL "/en-US/general-parent"
    And I expect the node with aggregate identifier "hidden-general" to be explicitly tagged "disabled"
    And the node "hidden-general" in dimension '{"language":"en_US"}' should resolve to URL "/en-US/general-parent/generalization"
    And no node should match URL "/en-US/general-parent/generalization"

    When I am in dimension space point {"language":"en"}
    Then I expect the node with aggregate identifier "general-parent" to not contain the tag "disabled"
    And the node "general-parent" in dimension '{"language":"en"}' should resolve to URL "/en-GB/general-parent"
    And the URL "/en-GB/general-parent" should match the node "general-parent" in dimension '{"language":"en"}'
    And I expect the node with aggregate identifier "hidden-general" to be explicitly tagged "disabled"
    And the node "hidden-general" in dimension '{"language":"en"}' should resolve to URL "/en-GB/general-parent/generalization"
    And no node should match URL "/en-UK/general-parent/generalization"

  Scenario: Create variants of all kinds - to new parents
    Given using the following content dimensions:
      | Identifier | Values                                | Generalizations                                |
      | example    | general, source, spec, peer, peerSpec | spec->source->general, peerSpec->peer->general |
    And using the following node types:
    """yaml
    'Neos.Neos:Sites':
      superTypes:
        'Neos.ContentRepository:Root': true
    'Neos.Neos:Document':
      properties:
        uriPathSegment:
          type: string
    'Neos.Neos:Site':
      superTypes:
        'Neos.Neos:Document': true
    """

    And using identifier "default", I define a content repository
    And I am in content repository "default"
    And I am user identified by "initiating-user-identifier"
    And the command CreateRootWorkspace is executed with payload:
      | Key                | Value           |
      | workspaceName      | "live"          |
      | newContentStreamId | "cs-identifier" |
    And I am in workspace "live"
    And the command CreateRootNodeAggregateWithNode is executed with payload:
      | Key             | Value                    |
      | nodeAggregateId | "lady-eleonode-rootford" |
      | nodeTypeName    | "Neos.Neos:Sites"        |
    When the following CreateNodeAggregateWithNode commands are executed:
      | nodeAggregateId            | originDimensionSpacePoint | parentNodeAggregateId      | nodeTypeName       | initialPropertyValues                |
      | shernode-homes             | {"example": "general"}    | lady-eleonode-rootford     | Neos.Neos:Site     | {}                                   |
      | sir-david-nodenborough     | {"example": "general"}    | shernode-homes             | Neos.Neos:Document | {"uriPathSegment": "nodenborough"}   |
      | sir-nodeward-nodington-iii | {"example": "general"}    | shernode-homes             | Neos.Neos:Document | {"uriPathSegment": "nodington-iii"}  |
      | nody-mc-specface           | {"example": "general"}    | sir-nodeward-nodington-iii | Neos.Neos:Document | {"uriPathSegment": "mc-specface"}    |
      | nody-mc-generalface        | {"example": "source"}     | sir-nodeward-nodington-iii | Neos.Neos:Document | {"uriPathSegment": "mc-generalface"} |
      | nody-mc-peerface           | {"example": "source"}     | sir-nodeward-nodington-iii | Neos.Neos:Document | {"uriPathSegment": "mc-peerface"}    |
    And A site exists for node name "site"
    And the sites configuration is:
    """yaml
    Neos:
      Neos:
        sites:
          'site':
            preset: default
            uriPathSuffix: ''
            contentDimensions:
              resolver:
                factoryClassName: Neos\Neos\FrontendRouting\DimensionResolution\Resolver\UriPathResolverFactory
                options:
                  segments:
                    -
                      dimensionIdentifier: example
                      dimensionValueMapping:
                        general: general
                        source: source
                        spec: spec
                        peer: peer
                        peerSpec: peerSpec
    """
    # We do not care for setting siblings here as they do not affect the hierarchy
    When the command CreateNodeVariant is executed with payload:
      | Key                   | Value                    |
      | nodeAggregateId       | "nody-mc-specface"       |
      | sourceOrigin          | {"example":"general"}    |
      | targetOrigin          | {"example":"source"}     |
      | parentNodeAggregateId | "sir-david-nodenborough" |
    When the command CreateNodeVariant is executed with payload:
      | Key                   | Value                    |
      | nodeAggregateId       | "nody-mc-generalface"    |
      | sourceOrigin          | {"example":"source"}     |
      | targetOrigin          | {"example":"general"}    |
      | parentNodeAggregateId | "sir-david-nodenborough" |
    When the command CreateNodeVariant is executed with payload:
      | Key                   | Value                    |
      | nodeAggregateId       | "nody-mc-peerface"       |
      | sourceOrigin          | {"example":"source"}     |
      | targetOrigin          | {"example":"peer"}       |
      | parentNodeAggregateId | "sir-david-nodenborough" |

    When I am in dimension space point {"language": "general"}
    Then the URL "/general/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"language":"general"}'
    And the node "sir-david-nodenborough" in dimension '{"language":"general"}' should resolve to URL "/general/nodenborough"
    And the URL "/general/nodington-iii" should match the node "sir-nodeward-nodington-iii" in dimension '{"language":"general"}'
    And the node "sir-nodeward-nodington-iii" in dimension '{"language":"general"}' should resolve to URL "/general/nodington-iii"
    And the URL "/general/nodington-iii/mc-specface" should match the node "nody-mc-specface" in dimension '{"language":"general"}'
    And the node "nody-mc-specface" in dimension '{"language":"general"}' should resolve to URL "/general/nodington-iii/mc-specface"
    And the node "nody-mc-peerface" in dimension '{"language":"general"}' should not resolve to an URL
    And the URL "/general/nodenborough/mc-generalface" should match the node "nody-mc-generalface" in dimension '{"language":"general"}'
    And the node "nody-mc-generalface" in dimension '{"language":"general"}' should resolve to URL "/general/nodenborough/mc-generalface"

    When I am in dimension space point {"language": "source"}
    Then the URL "/source/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"language":"source"}'
    And the node "sir-david-nodenborough" in dimension '{"language":"source"}' should resolve to URL "/source/nodenborough"
    And the URL "/source/nodington-iii" should match the node "sir-nodeward-nodington-iii" in dimension '{"language":"source"}'
    And the node "sir-nodeward-nodington-iii" in dimension '{"language":"source"}' should resolve to URL "/general/nodington-iii"
    And the URL "/source/nodenborough/mc-specface" should match the node "nody-mc-specface" in dimension '{"language":"source"}'
    And the node "nody-mc-specface" in dimension '{"language":"source"}' should resolve to URL "/source/nodenborough/mc-specface"
    And the URL "/source/nodenborough/mc-peerface" should match the node "nody-mc-peerface" in dimension '{"language":"source"}'
    And the node "nody-mc-peerface" in dimension '{"language":"source"}' should resolve to URL "/source/nodenborough/mc-peerface"
    And the URL "/source/nodington-iii/mc-generalface" should match the node "nody-mc-generalface" in dimension '{"language":"source"}'
    And the node "nody-mc-generalface" in dimension '{"language":"general"}' should resolve to URL "/general/nodington-iii/mc-generalface"

    When I am in dimension space point {"language": "spec"}
    Then the URL "/source/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"language":"spec"}'
    And the node "sir-david-nodenborough" in dimension '{"language":"spec"}' should resolve to URL "/source/nodenborough"
    And the URL "/source/nodington-iii" should match the node "sir-nodeward-nodington-iii" in dimension '{"language":"spec"}'
    And the node "sir-nodeward-nodington-iii" in dimension '{"language":"spec"}' should resolve to URL "/general/nodington-iii"
    And the URL "/source/nodenborough/mc-specface" should match the node "nody-mc-specface" in dimension '{"language":"spec"}'
    And the node "nody-mc-specface" in dimension '{"language":"spec"}' should resolve to URL "/source/nodenborough/mc-specface"
    And the URL "/source/nodenborough/mc-peerface" should match the node "nody-mc-peerface" in dimension '{"language":"spec"}'
    And the node "nody-mc-peerface" in dimension '{"language":"spec"}' should resolve to URL "/source/nodenborough/mc-peerface"
    And the URL "/source/nodington-iii/mc-generalface" should match the node "nody-mc-generalface" in dimension '{"language":"spec"}'
    And the node "nody-mc-generalface" in dimension '{"language":"spec"}' should resolve to URL "/general/nodington-iii/mc-generalface"

    When I am in dimension space point {"language": "peer"}
    Then the URL "/source/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"language":"peer"}'
    And the node "sir-david-nodenborough" in dimension '{"language":"peer"}' should resolve to URL "/source/nodenborough"
    And the URL "/source/nodington-iii" should match the node "sir-nodeward-nodington-iii" in dimension '{"language":"peer"}'
    And the node "sir-nodeward-nodington-iii" in dimension '{"language":"peer"}' should resolve to URL "/general/nodington-iii"
    And the URL "/source/nodington-iii/mc-specface" should match the node "nody-mc-specface" in dimension '{"language":"peer"}'
    And the node "nody-mc-specface" in dimension '{"language":"peer"}' should resolve to URL "/source/nodington-iii/mc-specface"
    And the URL "/source/nodenborough/mc-peerface" should match the node "nody-mc-peerface" in dimension '{"language":"peer"}'
    And the node "nody-mc-peerface" in dimension '{"language":"peer"}' should resolve to URL "/source/nodenborough/mc-peerface"
    And the URL "/source/nodington-iii/mc-generalface" should match the node "nody-mc-generalface" in dimension '{"language":"peer"}'
    And the node "nody-mc-generalface" in dimension '{"language":"peer"}' should resolve to URL "/general/nodington-iii/mc-generalface"

    When I am in dimension space point {"language": "peerSpec"}
    Then the URL "/source/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"language":"peerSpec"}'
    And the node "sir-david-nodenborough" in dimension '{"language":"peerSpec"}' should resolve to URL "/source/nodenborough"
    And the URL "/source/nodington-iii" should match the node "sir-nodeward-nodington-iii" in dimension '{"language":"peerSpec"}'
    And the node "sir-nodeward-nodington-iii" in dimension '{"language":"peerSpec"}' should resolve to URL "/general/nodington-iii"
    And the URL "/source/nodington-iii/mc-specface" should match the node "nody-mc-specface" in dimension '{"language":"peerSpec"}'
    And the node "nody-mc-specface" in dimension '{"language":"peerSpec"}' should resolve to URL "/source/nodington-iii/mc-specface"
    And the URL "/source/nodenborough/mc-peerface" should match the node "nody-mc-peerface" in dimension '{"language":"peerSpec"}'
    And the node "nody-mc-peerface" in dimension '{"language":"peerSpec"}' should resolve to URL "/source/nodenborough/mc-peerface"
    And the URL "/source/nodington-iii/mc-generalface" should match the node "nody-mc-generalface" in dimension '{"language":"peerSpec"}'
    And the node "nody-mc-generalface" in dimension '{"language":"peerSpec"}' should resolve to URL "/general/nodington-iii/mc-generalface"
